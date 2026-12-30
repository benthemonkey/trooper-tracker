#!/bin/bash
#
# Laravel's scheduler, once a minute, from a cron job that runs every 10 minutes.
#
# Laravel runs a task only when `schedule:run` starts in that task's minute, and the DreamHost
# panel allows at most 12 run times an hour, so a */10 `schedule:run` skips most hourly and daily
# tasks (and every `dailyAt('09:15')`). This script is that 10-minute job: it runs `schedule:run`
# at the start of each minute left in the current 10-minute window, sleeping in between, and exits
# before the next window's run starts.
#
# The windows start 7 minutes past (:07-:16, :17-:26, ...), so the panel job runs at :07, :17,
# ..., :57. DreamHost sometimes starts a job a minute or more late, and the minutes a late start
# loses are then :07-:09, where only every-minute tasks are due. The :00 and :30 minutes (the
# hourly user sync and every daily and weekly task) fall a few minutes into a window, and a slow
# task at :00 still has six minutes before the next run's start.
#
#   tt-staging-schedule.sh          the cron job
#   tt-staging-schedule.sh --once   one `schedule:run` now, output shown, no lock (check-cron.sh)
#
# One line per minute goes to ~/tt-staging-logs/tt-staging-schedule.log: when, ok/FAIL/MISSED,
# how long it took and which tasks ran. Past TT_SCHEDULE_LOG_MAX bytes it moves to .log.1.
# A minute shows MISSED when the minute before it was still running when it ended, or when this
# run started after it; a minute with no line at all means the process wasn't running
# (DreamHost's procwatch killed it, or the panel job didn't start).
#
PHP=${TT_PHP:-/usr/local/php84/bin/php}
APP=${TT_APP_DIR:-$HOME/trooper-tracker/tracker-app}
LOG=${TT_SCHEDULE_LOG:-$HOME/tt-staging-logs/tt-staging-schedule.log}
LOG_MAX=${TT_SCHEDULE_LOG_MAX:-524288}
LOCK=${TT_SCHEDULE_LOCK:-$HOME/.tt-staging-schedule.lock}
# Seconds in a minute, in the cron job's interval, and past the hour that the windows start
# (the panel job's minute). Only the tests change these.
TICK=${TT_SCHEDULE_TICK:-60}
WINDOW=${TT_SCHEDULE_WINDOW:-600}
OFFSET=${TT_SCHEDULE_OFFSET:-420}

mkdir -p "$(dirname "$LOG")"

now_ms() { date +%s%3N; }

# log <epoch of the minute> <text>; keeps the file under LOG_MAX
log_line()
{
    if [ -f "$LOG" ] && [ "$(wc -c < "$LOG")" -gt "$LOG_MAX" ]
    then
        mv -f "$LOG" "$LOG.1"
    fi
    printf '%s %s\n' "$(date -d "@$1" '+%F %T')" "$2" >> "$LOG"
}

# run_tick <epoch of the minute> [show]: one schedule:run; output shown only with "show"
run_tick()
{
    local minute=$1 started out status took ran late=""
    started=$(now_ms)
    out=$(cd "$APP" && "$PHP" artisan schedule:run --no-interaction 2>&1)
    status=$?
    took=$(( $(now_ms) - started ))
    [ "${2:-}" = show ] && printf '%s\n' "$out"

    # "  2026-12-28 10:00:00 Running ['artisan' tracker:sync-users] ....... 1s DONE"
    ran=$(printf '%s\n' "$out" | sed -n "s/.*Running \['artisan' \([^] ]*\).*/\1/p" | paste -sd, -)
    [ $(( started / 1000 - minute )) -ge 2 ] && late=" (started $(( started / 1000 - minute ))s late)"

    if [ $status = 0 ]
    then
        log_line "$minute" "ok $((took / 1000)).$(printf '%03d' $((took % 1000)) | cut -c1)s${late} ${ran:-nothing due}"
    else
        log_line "$minute" "FAIL exit $status after $((took / 1000))s${late} ${ran:-}"
        printf '%s\n' "$out" | tail -n 5 | cut -c1-200 | sed 's/^/    /' >> "$LOG"
    fi
    return $status
}

if [ "${1:-}" = --once ]
then
    now=$(( $(now_ms) / 1000 ))
    run_tick "$now" show
    exit
fi

exec 9> "$LOCK"
if ! flock -n 9
then
    now=$(( $(now_ms) / 1000 ))
    log_line $(( now - now % TICK )) "SKIP another run still holds $LOCK"
    exit 0
fi

sleeper=""
trap '[ -n "$sleeper" ] && kill "$sleeper" 2>/dev/null; log_line $(( $(now_ms) / 1000 / TICK * TICK )) "STOPPED by a signal"; exit 143' TERM INT HUP

now=$(( $(now_ms) / 1000 ))
minute=$(( now - now % TICK ))
window_start=$(( now - (now - OFFSET) % WINDOW ))
window_end=$(( window_start + WINDOW ))
failed=0

# minutes of this window that passed before the panel job started us
for (( m = window_start; m < minute; m += TICK ))
do
    log_line "$m" "MISSED (this run started $(( now - window_start ))s into its window)"
done

while [ $minute -lt $window_end ]
do
    wait_ms=$(( minute * 1000 - $(now_ms) ))
    # sleep in the background and wait, so a TERM is handled at once rather than after the sleep
    if [ $wait_ms -gt 0 ]
    then
        sleep "$((wait_ms / 1000)).$(printf '%03d' $((wait_ms % 1000)))" &
        sleeper=$!
        wait $sleeper
        sleeper=""
    fi

    if [ $(( $(now_ms) / 1000 )) -ge $(( minute + TICK )) ]
    then
        log_line "$minute" "MISSED (the minute before was still running)"
    else
        run_tick "$minute" || failed=1
    fi
    minute=$(( minute + TICK ))
done

exit $failed
