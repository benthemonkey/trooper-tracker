# Midwest Garrison staging

A copy of trooper-tracker on the Midwest DreamHost account, filled with real data from the live
legacy (TT1.0) tracker and rebuilt from it every week. Changes made on staging don't survive the
next rebuild. It can read the live forum (OAuth login) but never writes to it: no XenForo API key,
plus `XENFORO_READ_ONLY=true`. Mail goes to the log.

| File | Goes to |
|---|---|
| `tt-staging-refresh.sh` | run in place from the clone (cron) |
| `tt-staging-update.sh` | run in place from the clone, to deploy new code |
| `tt-staging-schedule.sh` | run in place from the clone (cron): Laravel's scheduler, once a minute |
| `env.staging.example` | `~/trooper-tracker/tracker-app/.env` (chmod 600) |
| `legacy-db.cnf.example` | `~/.tt-legacy-db.cnf` (chmod 600) |
| `legacy-uploads.htaccess` | `tracker-app/public/images/uploads/.htaccess` |
| `crontab.example` | the DreamHost panel's Cron Jobs (or `crontab -e`) |
| `check-cron.sh` | run in place from the clone, to test the cron jobs |
| `test-tt-staging-schedule.sh` | nowhere: tests `tt-staging-schedule.sh` (Linux or Docker, ~1 min) |

## How the rebuild works

Two databases, `mwg_tt_test_a` and `mwg_tt_test_b`. `.env` points at the live one. The script:

1. takes a lock, works out the idle DB, and refuses any name not matching `^mwg_tt_test_[ab]$`;
2. clears the config cache and checks artisan resolves the idle DB (it passes `DB_DATABASE` as an
   environment variable, which beats `.env`), then `migrate:fresh` on it;
3. copies the legacy DB in with `mysqldump --single-transaction` (a consistent read, no locks on
   the live site);
4. runs `MidwestGarrisonSeeder`;
5. checks troopers, events, sign-ups and guests against the legacy tables, then adds the testers'
   practice items (`StagingPracticeSeeder`: made-up people and events named "Practice", so each
   coordinator and command staff member meets every situation in the test walkthrough; a failure
   there is only logged) and drops the legacy tables from the staging DB;
6. points `.env` at the rebuilt DB, clears the cache, restarts the queue, and deletes files
   uploaded to staging since the last run.

Any failure stops before step 6, so the site keeps serving the previous copy. Output goes to
`~/tt-staging-logs/tt-staging-refresh.log`; only a failure prints to stderr, so cron mails only then.

Settings are environment variables with Midwest defaults (`TT_PHP`, `TT_LEGACY_DB`,
`TT_DB_A`/`TT_DB_B`, `TT_PHP_MEMORY`, `TT_MYSQLDUMP_OPTS`, ...; see the top of the script).
`TT_KEEP_LEGACY=1` keeps the legacy tables for debugging. Don't run `config:cache` on staging.
`tt-staging-update.sh` does cache routes (`route:cache`, after `optimize:clear`): that roughly halves
small requests, and plugin changes rebuild it.

## The scheduler

Laravel runs a task only when `schedule:run` starts in that task's minute, and the DreamHost panel
allows at most 12 run times an hour, so a `*/10` `schedule:run` misses most hourly and daily tasks
(and `dailyAt('09:15')` always). The panel job therefore runs `tt-staging-schedule.sh` every 10
minutes, at :07, :17, ... :57, with "Use locking" on. It runs `schedule:run --no-interaction` at
the start of each minute left in the current 10-minute window (:07-:16, :17-:26, ...), sleeping in
between, and exits before the next panel run. DreamHost sometimes starts the job a minute or more
late; the :07 start means the minutes that costs are :07-:09, never :00 or :30, where the hourly
user sync and the daily and weekly tasks run (seen on 2026-12-29 with :00 windows: 7 of 22 hourly
syncs lost). Panel command (Custom, minutes 7, 17, 27, 37, 47, 57, every hour, no email):

    TT_PHP=/usr/local/php84/bin/php $HOME/trooper-tracker/deploy/staging/tt-staging-schedule.sh >> /dev/null 2>&1

It holds a lock (`~/.tt-staging-schedule.lock`) on top of the panel's, so a second copy exits at
once. A minute that is still running when the next one starts delays it, and if it runs past
that one too, the one in between is logged `MISSED` (Laravel can't run a minute late). Each minute
adds a line to `~/tt-staging-logs/tt-staging-schedule.log`: `ok` with the tasks that ran,
`FAIL exit N` with the last lines of output, `MISSED` (also for minutes before a late start), `SKIP` (lock held) or `STOPPED` (killed by
a signal). Past 512 KB (about five days) it moves to `.log.1`. A gap with no lines means the
process was gone, e.g. DreamHost's procwatch killed it; it sleeps between minutes, so that
shouldn't happen, but if it does the next panel run carries on. `check-cron.sh` counts the `ok`
minutes in the last hour and runs one `schedule:run` with `--once` (no lock, output shown).

## Install

1. `git clone -b mwg/staging https://github.com/benthemonkey/trooper-tracker.git ~/trooper-tracker`
   (before step 3: the panel creates the web directory, and git won't clone into a non-empty one)
2. `cd ~/trooper-tracker/tracker-app && composer install --no-dev --optimize-autoloader`
3. DreamHost panel: subdomain with web directory `~/trooper-tracker/tracker-app/public`, PHP 8.4,
   Let's Encrypt. MySQL: databases `mwg_tt_test_a` and `mwg_tt_test_b` with one new user for
   both, and a Select-only user on `mwg_troop_tracker`.
4. Upload the prebuilt `public/build/` (built locally; the server needs no Node).
5. Write `.env` and `~/.tt-legacy-db.cnf` from the examples, then `php artisan key:generate` and
   `php artisan storage:link`.
6. Legacy photos: `cp ../deploy/staging/legacy-uploads.htaccess public/images/uploads/.htaccess`
   (redirects them to the live site; staging's own uploads go to `storage/app/public`).
7. Run `deploy/staging/tt-staging-refresh.sh` by hand, time it, read the log.
8. Add the crontab lines.

## Update

Build `public/build` somewhere with Node, stamp it with the commit (`git rev-parse HEAD >
public/build/.commit`), tar it as `build/...`, copy it to the server, then:

    ~/trooper-tracker/deploy/staging/tt-staging-update.sh ~/tt-build.tar.gz [--refresh]

It pulls, runs `composer install`, swaps in the build, migrates the live staging DB, clears caches
and restarts the queue. When `.env` has `SENTRY_DSN` or `SENTRY_BROWSER_DSN`, the Composer step
uses upstream's plugin deploy tooling (`tracker-app/bin/plugin-packages.sh`) instead, so the
Sentry plugin's package is installed and the plugin turned on; if that package can't be
installed, it deploys without it and says so. That Composer run is skipped, apart from rebuilding the
autoloader, while the packages and lock files are as the last clean install left them; delete
`tracker-app/storage/app/plugin-deploy/staging-installed.sha256` to force it. The weekly refresh turns the plugin on in each
rebuilt copy when a DSN is set. The local rehearsal has no DSN, so Sentry stays off there. Ask (the
help assistant plugin) works the same way, keyed on `ANTHROPIC_API_KEY`. Analytics is turned on by
every update and refresh when `.env` has `POSTHOG_KEY` or `CLARITY_PROJECT_ID` (a key saved on the
Admin > Plugins page is lost at the next refresh), and each update ends by checking that the live
page loads it. It warns if the front end changed since the build it is serving.
`--refresh` also rebuilds the data now. To roll back: `git checkout <sha>`, then run it with
`TT_NO_PULL=1` and a build of that commit. Midwest's workspace has `deploy-staging.sh`, which does
all of it from Windows.
