#!/bin/bash
#
# Tests tt-staging-schedule.sh against a stand-in for php, with the minute shrunk to a second
# and the 10-minute window to 5 seconds (about a minute in all). Needs Linux (flock, GNU
# date); from the Midwest workspace on Windows:
#
#   docker run --rm -v "$(cygpath -m "$PWD/trooper-tracker/deploy/staging"):/s:ro" php:8.4-cli bash /s/test-tt-staging-schedule.sh
#
SCRIPT=$(cd "$(dirname "$0")" && pwd)/tt-staging-schedule.sh
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
fail=0

ok()  { printf '  ok    %s\n' "$*"; }
bad() { printf '  FAIL  %s\n' "$*"; fail=1; }
check() { local what=$1; shift; if "$@"; then ok "$what"; else bad "$what"; fi; }

# A php that records each call ("<ms> <cwd> <args>") and prints what schedule:run prints.
# STUB_SLOW_CALL / STUB_SLOW_FOR make the nth call slow, STUB_FAIL_CALL makes it fail.
mkdir -p "$WORK/bin" "$WORK/app"
cat > "$WORK/bin/php" <<'STUB'
#!/bin/bash
n=$(( $(cat "$STUB_DIR/count" 2>/dev/null || echo 0) + 1 ))
echo $n > "$STUB_DIR/count"
echo "$(date +%s%3N) $PWD $*" >> "$STUB_DIR/calls"
[ "$n" = "${STUB_SLOW_CALL:-}" ] && sleep "$STUB_SLOW_FOR"
[ "$n" = "${STUB_FAIL_CALL:-}" ] && { echo "  ERROR  boom"; exit 3; }
echo
echo "  2026-12-28 10:00:00 Running ['artisan' tracker:sync-users] ........ 1s DONE"
echo "  ⇂ '/usr/local/php84/bin/php' 'artisan' tracker:sync-users > '/dev/null' 2>&1"
echo "  2026-12-28 10:00:00 Running ['artisan' tracker:dispatch-queue-heartbeat] ... 0s DONE"
STUB
chmod +x "$WORK/bin/php"

# fresh state for a case; LOG, CALLS and the TT_ settings point into it
reset()
{
    CASE="$WORK/case$1"
    mkdir -p "$CASE"
    LOG="$CASE/schedule.log"
    CALLS="$CASE/calls"
    : > "$CALLS"
}

# the wrapper the way cron runs it: bare environment, settings passed in
wrapper()
{
    env -i HOME="$CASE" PATH=/usr/bin:/bin STUB_DIR="$CASE" \
        STUB_SLOW_CALL="${SLOW_CALL:-}" STUB_SLOW_FOR="${SLOW_FOR:-0}" STUB_FAIL_CALL="${FAIL_CALL:-}" \
        TT_PHP="$WORK/bin/php" TT_APP_DIR="$WORK/app" TT_SCHEDULE_LOG="$LOG" \
        TT_SCHEDULE_LOG_MAX="${LOG_MAX:-524288}" TT_SCHEDULE_LOCK="$WORK/lock" \
        TT_SCHEDULE_TICK=1 TT_SCHEDULE_WINDOW=5 TT_SCHEDULE_OFFSET="${WIN_OFFSET:-0}" \
        bash "$SCRIPT" "$@"
}

now_ms() { date +%s%3N; }

# sleep until <offset> ms into the next 5-second window; sets W to its start (seconds)
at_window()
{
    local t; t=$(now_ms)
    W=$(( t / 5000 * 5 + 5 ))
    local ms=$(( W * 1000 + $1 - t ))
    sleep "$((ms / 1000)).$(printf '%03d' $((ms % 1000)))"
}

calls() { wc -l < "$CALLS"; }
lines() { grep -c -- "$1" "$LOG" 2>/dev/null; }
call_secs() { awk '{print int($1 / 1000)}' "$CALLS" | paste -sd' ' -; }
# largest delay (ms) between a second starting and its call
max_delay() { awk '{d = $1 % 1000; if (d > m) m = d} END {print m + 0}' "$CALLS"; }

echo "== A whole window, bare environment"
reset 1
at_window 50
wrapper; status=$?
ended=$(now_ms)
check "exit 0" [ $status = 0 ]
check "one schedule:run per second: $(call_secs)" [ "$(call_secs)" = "$W $((W+1)) $((W+2)) $((W+3)) $((W+4))" ]
check "each starts at its second (latest $(max_delay) ms in)" [ "$(max_delay)" -lt 400 ]
check "ends before the next window ($(( ended - (W + 5) * 1000 )) ms)" [ $ended -lt $(( (W + 5) * 1000 + 400 )) ]
check "runs 'artisan schedule:run --no-interaction' in the app folder" \
    [ "$(cut -d' ' -f2- "$CALLS" | sort -u)" = "$WORK/app artisan schedule:run --no-interaction" ]
check "one ok line per run, naming the tasks" [ "$(lines ' ok .* tracker:sync-users,tracker:dispatch-queue-heartbeat$')" = 5 ]
check "log line starts with the run's minute" grep -q "^$(date -d "@$W" '+%F %T') ok" "$LOG"

echo "== Started halfway through a window"
reset 2
at_window 2500
wrapper
check "runs the rest of the window: $(call_secs)" [ "$(call_secs)" = "$((W+2)) $((W+3)) $((W+4))" ]
check "logs the two minutes it started after as MISSED" [ "$(lines ' MISSED (this run started 2s into its window)')" = 2 ]
check "first MISSED line is the window's first minute" grep -q "^$(date -d "@$W" '+%F %T') MISSED" "$LOG"

echo "== Windows that start past the boundary (the panel job at :07, :17, ...)"
reset 10
at_window 2050
WIN_OFFSET=2 wrapper
ended=$(now_ms)
check "runs the window from its offset: $(call_secs)" [ "$(call_secs)" = "$((W+2)) $((W+3)) $((W+4)) $((W+5)) $((W+6))" ]
check "nothing MISSED" [ "$(lines ' MISSED ')" = 0 ]
check "ends before the next window's start" [ $ended -lt $(( (W + 7) * 1000 + 400 )) ]
reset 11
at_window 1500
WIN_OFFSET=2 wrapper
check "started before its offset, it finishes the previous window: $(call_secs)" [ "$(call_secs)" = "$((W+1))" ]
check "and logs that window's earlier minutes as MISSED" [ "$(lines ' MISSED ')" = 4 ]

echo "== A second copy while one runs"
reset 3
at_window 50
wrapper & first=$!
sleep 0.3
t=$(now_ms); wrapper; status=$?; took=$(( $(now_ms) - t ))
check "exits 0 at once (${took} ms)" [ $status = 0 -a $took -lt 500 ]
check "logs a SKIP line" [ "$(lines ' SKIP another run')" = 1 ]
wait $first
check "nothing runs twice ($(calls) runs)" [ "$(calls)" = 5 ]

echo "== A run that takes longer than a minute"
reset 4
at_window 50
SLOW_CALL=2 SLOW_FOR=2.2 wrapper
ended=$(now_ms)
check "the minute it ran over is MISSED, the next runs: $(call_secs)" [ "$(call_secs)" = "$W $((W+1)) $((W+3)) $((W+4))" ]
check "one MISSED line" [ "$(lines ' MISSED ')" = 1 ]
check "still ends before the next window" [ $ended -lt $(( (W + 5) * 1000 + 400 )) ]

echo "== A failing run"
reset 5
at_window 50
FAIL_CALL=1 wrapper; status=$?
check "exit 1" [ $status = 1 ]
fail_with_output() { grep -A1 ' FAIL exit 3 ' "$LOG" | grep -q '^    .*boom'; }
check "FAIL line with the exit code and output" fail_with_output
check "the other minutes still run ($(calls))" [ "$(calls)" = 5 ]

echo "== Stopped by a signal"
reset 6
at_window 50
wrapper & pid=$!
sleep 1.5
kid=$(cat /proc/$pid/task/$pid/children)  # the script itself, under the background subshell
t=$(now_ms); kill -TERM $kid; wait $pid; status=$?; took=$(( $(now_ms) - t ))
check "exits at once (${took} ms, status $status)" [ $took -lt 500 -a $status = 143 ]
check "logs STOPPED" [ "$(lines ' STOPPED by a signal')" = 1 ]
check "lock released" flock -n "$WORK/lock" true

echo "== Log size cap"
reset 7
head -c 300 /dev/zero | tr '\0' x > "$LOG"
LOG_MAX=200 wrapper --once > /dev/null
check "a log over the cap moves to .1" [ "$(wc -c < "$LOG.1")" = 300 -a "$(wc -l < "$LOG")" = 1 ]
at_window 50
LOG_MAX=200 wrapper
check "stays under cap + one line ($(wc -c < "$LOG") bytes)" [ "$(wc -c < "$LOG")" -lt 400 ]

echo "== --once"
reset 8
at_window 50
wrapper & loop=$!
sleep 0.3
out=$(wrapper --once); status=$?
wait $loop
check "runs while the cron job holds the lock ($(calls) runs)" [ "$(calls)" = 6 ]
check "shows schedule:run's output" grep -q "Running \['artisan' tracker:sync-users\]" <<< "$out"
reset 9
FAIL_CALL=1 wrapper --once > /dev/null; status=$?
check "passes on schedule:run's exit status ($status)" [ $status = 3 ]

echo
[ $fail = 0 ] && echo "All good." || echo "Something failed (FAIL lines above)."
exit $fail
