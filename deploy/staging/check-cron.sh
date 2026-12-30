#!/bin/bash
#
# Checks the staging cron jobs by running them the way cron does (bare environment, no
# profile), instead of waiting for the next tick. Pass --refresh to also run the weekly
# rebuild now (about a minute; staging stays up while it runs).
#
PHP=${TT_PHP:-/usr/local/php84/bin/php}
APP=${TT_APP_DIR:-$HOME/trooper-tracker/tracker-app}
fail=0

ok()  { printf '  ok    %s\n' "$*"; }
bad() { printf '  FAIL  %s\n' "$*"; fail=1; }

# what cron gives a job: no profile, a bare PATH. A missing or placeholder job isn't run.
runcron() { [[ -n $1 && $1 != *CHANGE_ME* ]] || return 1; env -i HOME="$HOME" LOGNAME="$USER" USER="$USER" PATH=/usr/bin:/bin SHELL=/bin/sh /bin/sh -c "$1"; }

waiting_jobs() { (cd "$APP" && "$PHP" artisan tinker --execute 'echo DB::table("tt_jobs")->count();' 2>/dev/null); }

cron=$(crontab -l)

# the command inside the panel's: setlock -n <lock> sh -c '<command>'. The panel can end the
# command with " ; ", which would stop the "${cmd% >> /dev/null 2>&1}" trims below from matching.
command_for() { printf '%s\n' "$cron" | grep -v '^#' | grep -- "$1" | head -1 | sed -E -e "s/.*sh -c '(.*)'$/\1/" -e 's/[[:space:];]+$//'; }
schedule_for() { printf '%s\n' "$cron" | grep -v '^#' | grep -- "$1" | head -1 | awk '{print $1, $2, $3, $4, $5}'; }

echo "== Cron entries"
for job in tt-staging-refresh.sh tt-staging-schedule.sh queue:work
do
    cmd=$(command_for "$job")

    if [ -z "$cmd" ] && [ $job = tt-staging-schedule.sh ] && [ -n "$(command_for schedule:run)" ]
    then
        bad "scheduler: still the old */10 schedule:run job, which skips most hourly and daily tasks; change its command to the one in crontab.example"
    elif [ -z "$cmd" ]
    then
        bad "$job: no cron job"
    elif [[ $cmd == *CHANGE_ME* ]]
    then
        bad "$job: still says CHANGE_ME"
    else
        ok "$job [$(schedule_for "$job")]: $cmd"
    fi
done

[[ $(printf '%s\n' "$cron" | grep -v '^#' | grep -c -- 'setlock.*\(tt-staging-refresh\|tt-staging-schedule\|queue:work\)') -eq 3 ]] \
    && ok "all three use locking" \
    || bad "not all three staging jobs use \"Use locking\" (setlock)"

# tt-staging-schedule.sh's windows start at :07, :17, ...; a job started at :00, :10, ... runs
# only the first 7 minutes of each window and leaves :07-:09 to nobody
sched_minutes=$(schedule_for tt-staging-schedule.sh | awk '{print $1}')
case $sched_minutes in
    "") ;;
    7,17,27,37,47,57|7-59/10|7-57/10) ok "scheduler runs at :07, :17, ... :57" ;;
    *) bad "scheduler runs at minute(s) '$sched_minutes'; set the panel job to Custom, minutes 7, 17, 27, 37, 47, 57" ;;
esac

refresh=$(command_for tt-staging-refresh.sh)
sched=$(command_for tt-staging-schedule.sh)
queue=$(command_for queue:work)

echo "== Refresh script"
#  the panel commands spell the home directory $HOME
script=$(printf '%s\n' "$refresh" | grep -o '[^ ]*tt-staging-refresh\.sh')
script=${script//\$HOME/$HOME}
tt_php=$(printf '%s\n' "$refresh" | sed -nE 's/.*TT_PHP=([^ ]+).*/\1/p')
[ -x "$script" ] && ok "$script is executable" || bad "$script is missing or not executable"
[ -x "$tt_php" ] && ok "TT_PHP $tt_php exists" || bad "TT_PHP '$tt_php' is missing"

if [[ ${1:-} == --refresh ]]
then
    echo "   running the refresh now..."
    runcron "$refresh" && ok "refresh: $(tail -1 "$HOME/tt-staging-logs/tt-staging-refresh.log")" \
        || bad "refresh didn't run or failed; see above and ~/tt-staging-logs/tt-staging-refresh.log"
fi

echo "== Scheduler (run once, output shown)"
sched_log=$HOME/tt-staging-logs/tt-staging-schedule.log
if [ -f "$sched_log" ]
then
    # the cron job logs a line a minute; fewer than ~60 in the last hour means minutes are lost
    since=$(date -d '-1 hour' '+%F %T')
    ran=$(awk -v since="$since" '/^[0-9]/ && $1 " " $2 >= since && $3 == "ok"' "$sched_log" | wc -l)
    other=$(awk -v since="$since" '/^[0-9]/ && $1 " " $2 >= since && $3 != "ok"' "$sched_log" | awk '{print $3}' | sort | uniq -c | awk '{printf "%s%s %s", sep, $1, $2; sep = ", "}')
    [ "$ran" -ge 58 ] && ok "$ran ok minutes in the last hour${other:+ (also: $other)}" \
        || bad "only $ran ok minutes in the last hour${other:+ (also: $other)}; see $sched_log"
else
    bad "no $sched_log yet (the cron job hasn't run since it changed)"
fi
before=$(waiting_jobs)
if [ -n "$sched" ] && runcron "${sched% >> /dev/null 2>&1} --once"
then
    ok "schedule:run worked (waiting jobs: $before -> $(waiting_jobs))"
else
    bad "schedule:run didn't run (see above)"
fi

echo "== Queue (run once, output shown)"
if runcron "${queue% >> /dev/null 2>&1}"
then
    left=$(waiting_jobs)
    [ "$left" = 0 ] && ok "queue:work drained the queue (waiting jobs: 0)" \
        || bad "queue:work ran but $left job(s) are still waiting"
else
    bad "queue:work didn't run (see above)"
fi

echo
[ $fail = 0 ] && echo "All good." || echo "Something needs fixing (FAIL lines above)."
exit $fail
