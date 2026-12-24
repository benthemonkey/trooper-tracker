#!/bin/bash
#
# Rebuild the trooper-tracker staging copy from the live legacy (TT1.0) tracker database.
#
# Imports into whichever of TT_DB_A / TT_DB_B the site is NOT using, checks the result, then
# points .env at it. A failure at any step leaves the current copy live, untouched. Anything
# changed on staging since the last run is discarded. Run weekly from cron, or by hand for an
# on-demand refresh. Setup: deploy/staging/README.md.
#
# Output goes to TT_LOG_FILE. Only a failure prints to stderr, so cron mails only then.
#
set -Eeuo pipefail

APP_DIR="${TT_APP_DIR:-$HOME/trooper-tracker/tracker-app}"
PHP="${TT_PHP:-php}"
PHP_MEMORY="${TT_PHP_MEMORY:-1024M}"
# Not ~/logs: DreamHost owns that folder (web server logs) and it is read-only
LOG_FILE="${TT_LOG_FILE:-$HOME/tt-staging-logs/tt-staging-refresh.log}"
LOCK_FILE="${TT_LOCK_FILE:-$HOME/.tt-staging-refresh.lock}"
# [client] host/user/password with read access to the legacy DB (see legacy-db.cnf.example)
LEGACY_CNF="${TT_LEGACY_CNF:-$HOME/.tt-legacy-db.cnf}"
LEGACY_DB="${TT_LEGACY_DB:-mwg_troop_tracker}"
# Space-separated table list; empty copies the whole legacy DB
LEGACY_TABLES="${TT_LEGACY_TABLES:-}"
MYSQLDUMP_OPTS="${TT_MYSQLDUMP_OPTS:-}"
# Extra [client] option-file lines for the staging DB connection, e.g. "skip-ssl-verify-server-cert"
MYSQL_CNF_EXTRA="${TT_MYSQL_CNF_EXTRA:-}"
DB_A="${TT_DB_A:-mwg_tt_test_a}"
DB_B="${TT_DB_B:-mwg_tt_test_b}"
DB_PATTERN="${TT_DB_PATTERN:-^mwg_tt_test_[ab]$}"
SEEDER="${TT_SEEDER:-MidwestGarrisonSeeder}"
FORUM_SEEDER="${TT_FORUM_SEEDER:-TroopTracker\\Plugins\\Xenforo\\Database\\Seeders\\MidwestGarrisonForumSeeder}"
PLACEHOLDER_ID="${TT_PLACEHOLDER_ID:-240}"
# Allowed shortfall of imported shifts and sign-ups vs legacy (duplicate legacy shifts are merged;
# 0 on the 2026-10 data)
SIGNUP_TOLERANCE="${TT_SIGNUP_TOLERANCE:-5}"
KEEP_LEGACY="${TT_KEEP_LEGACY:-0}"
# Test hook for the rehearsal: fail after this step (migrate|copy|seed|check)
FAIL_AFTER="${TT_FAIL_AFTER:-}"

mkdir -p "$(dirname "$LOG_FILE")"
exec 3>&2
exec >>"$LOG_FILE" 2>&1

STAGE_CNF=""

# Each message names a step; the time the one before it took goes on its own line first
STEP_AT=""
log()
{
    [ -z "$STEP_AT" ] || printf '    took %ss\n' "$((SECONDS - STEP_AT))"
    STEP_AT=$SECONDS
    printf '%s %s\n' "$(date '+%F %T')" "$*"
}

fail()
{
    trap - ERR
    log "FAILED: $*"
    printf 'tt-staging-refresh failed: %s (log: %s)\n' "$*" "$LOG_FILE" >&3
    exit 1
}

cleanup() { [ -n "$STAGE_CNF" ] && rm -f "$STAGE_CNF"; }

trap 'fail "line $LINENO: $BASH_COMMAND"' ERR
trap cleanup EXIT

# Value of KEY in .env, without surrounding quotes
env_value()
{
    local line
    line=$(grep -E "^$1=" .env | tail -n 1) || true
    line="${line#*=}"
    line="${line%\"}"; line="${line#\"}"
    line="${line%\'}"; line="${line#\'}"
    printf '%s' "$line"
}

# Artisan against the idle DB. A real env var beats .env (Dotenv never overwrites one), which
# only fails if config is cached, so that is ruled out below. Cache and queue are kept off the
# live site's: the import must not leave cached values or queued jobs behind.
idle_artisan()
{
    DB_DATABASE="$IDLE" CACHE_STORE=array QUEUE_CONNECTION=null \
        "$PHP" -d memory_limit="$PHP_MEMORY" artisan "$@" --no-interaction
}

q() { mysql --defaults-extra-file="$STAGE_CNF" -N -B "$IDLE" -e "$1"; }

checkpoint() { [ "$FAIL_AFTER" != "$1" ] || fail "TT_FAIL_AFTER=$1 (rehearsal)"; }

exec 9>"$LOCK_FILE"
flock -n 9 || fail "another refresh is still running"

cd "$APP_DIR"
SECONDS=0

[ -f .env ] || fail "no .env in $APP_DIR"
[ -r "$LEGACY_CNF" ] || fail "cannot read $LEGACY_CNF"
[ "$(env_value DB_CONNECTION)" = mysql ] || fail ".env DB_CONNECTION must be mysql"

ACTIVE=$(env_value DB_DATABASE)
case "$ACTIVE" in
    "$DB_A") IDLE="$DB_B" ;;
    "$DB_B") IDLE="$DB_A" ;;
    *) fail ".env DB_DATABASE ($ACTIVE) is neither $DB_A nor $DB_B" ;;
esac

for db in "$ACTIVE" "$IDLE"
do
    [[ "$db" =~ $DB_PATTERN ]] || fail "$db does not match $DB_PATTERN"
    [ "$db" != "$LEGACY_DB" ] || fail "$db is the legacy database"
done

log "start: live=$ACTIVE, rebuilding $IDLE from $LEGACY_DB"

"$PHP" artisan config:clear --no-interaction
[ ! -f bootstrap/cache/config.php ] || fail "config is still cached"
resolved=$(idle_artisan config:show database.connections.mysql.database)
grep -qw -- "$IDLE" <<< "$resolved" \
    || fail "artisan does not resolve DB_DATABASE to $IDLE; refusing to wipe anything"

STAGE_CNF=$(mktemp)
chmod 600 "$STAGE_CNF"
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n%s\n' \
    "$(env_value DB_HOST)" "$(env_value DB_PORT)" "$(env_value DB_USERNAME)" "$(env_value DB_PASSWORD)" \
    "$MYSQL_CNF_EXTRA" > "$STAGE_CNF"

log "migrate:fresh $IDLE"
idle_artisan migrate:fresh --force
checkpoint migrate

log "copy $LEGACY_DB -> $IDLE"
# word splitting of the option and table lists is intended
# shellcheck disable=SC2086
mysqldump --defaults-extra-file="$LEGACY_CNF" --single-transaction --skip-lock-tables --no-tablespaces \
    --skip-triggers $MYSQLDUMP_OPTS "$LEGACY_DB" $LEGACY_TABLES \
    | mysql --defaults-extra-file="$STAGE_CNF" "$IDLE"
checkpoint copy

log "seed $SEEDER"
idle_artisan db:seed --class="$SEEDER" --force
#   the forum integration is a plugin: enable it (which runs its migrations and copies the XENFORO_*
#   values from .env), then set the forum ids and thread links while the legacy tables are still here
log "enable xenforo plugin"
idle_artisan plugins:enable xenforo
idle_artisan db:seed --class="$FORUM_SEEDER" --force
#   Midwest's form for troops the tracker doesn't have (pre-tracker and other garrisons)
log "enable outside-troops plugin"
idle_artisan plugins:enable outside-troops
#   Wrapped (the yearly recap) for the testers, without its "your Wrapped is ready" notices, and
#   with the music from WRAPPED_MUSIC_URL in .env when set
log "enable wrapped plugin"
idle_artisan plugins:enable wrapped
idle_artisan db:seed --class='Database\Seeders\MidwestGarrison\StagingWrappedSeeder' --force
#   music saved on the plugin page is lost with the old copy, so it has to be in .env
[ -n "$(env_value WRAPPED_MUSIC_URL)" ] || log "WARNING: Wrapped has no music: .env has no WRAPPED_MUSIC_URL"
#   Sentry only where .env has a DSN: the server, not the local rehearsal. If its Composer package
#   isn't installed yet it waits, and the next tt-staging-update.sh installs it and turns it on.
if [ -n "$(env_value SENTRY_DSN)$(env_value SENTRY_BROWSER_DSN)" ]
then
    log "enable sentry plugin"
    idle_artisan plugins:enable sentry
fi
#   Analytics (PostHog, Clarity) only where .env has a key. Keys saved on the Admin > Plugins page
#   are lost with the old copy, so they have to be in .env. Never worth failing the refresh for.
if [ -n "$(env_value POSTHOG_KEY)$(env_value CLARITY_PROJECT_ID)" ]
then
    log "enable analytics plugin"
    idle_artisan plugins:enable analytics || log "WARNING: could not enable the analytics plugin"
else
    log "WARNING: analytics stays off: .env has no POSTHOG_KEY or CLARITY_PROJECT_ID"
fi
#   Ask (help assistant) only where .env has an Anthropic key; like Sentry, it waits for its
#   package until tt-staging-update.sh has installed it. Members' own records (their sign-ups,
#   costumes, why they can't sign up) are on, so testers can ask about the event they're on; the
#   fresh database would otherwise reset it to off. updateSettings rewrites every key, so the
#   current values go back in with just that one changed.
if [ -n "$(env_value ANTHROPIC_API_KEY)" ]
then
    log "enable assistant plugin"
    idle_artisan plugins:enable assistant
    log "let ask read members' own records"
    idle_artisan tinker --execute='$m = app(App\Plugins\PluginManager::class); $m->updateSettings("assistant", array_merge($m->settings("assistant"), ["use_member_records" => true])); echo $m->setting("assistant", "use_member_records") ? "on" : "OFF", PHP_EOL;'
fi
checkpoint seed

log "check counts"
legacy_troopers=$(q "SELECT COUNT(*) FROM troopers")
#   a legacy event row with link > 0 is another shift of the event it links to
legacy_events=$(q "SELECT COUNT(*) FROM events WHERE link = 0")
legacy_shifts=$(q "SELECT COUNT(*) FROM events")
#   what the importer reads: sign-ups whose trooper and shift were imported, one per pair
legacy_signups=$(q "SELECT COUNT(DISTINCT s.troopid, s.trooperid) FROM event_sign_up s
    JOIN tt_troopers t ON t.id = s.trooperid JOIN tt_event_shifts h ON h.id = s.troopid
    WHERE s.trooperid <> $PLACEHOLDER_ID")
legacy_guests=$(q "SELECT COUNT(*) FROM event_sign_up s JOIN tt_event_shifts h ON h.id = s.troopid
    WHERE s.trooperid = $PLACEHOLDER_ID")
troopers=$(q "SELECT COUNT(*) FROM tt_troopers")
events=$(q "SELECT COUNT(*) FROM tt_events")
shifts=$(q "SELECT COUNT(*) FROM tt_event_shifts")
signups=$(q "SELECT COUNT(*) FROM tt_event_troopers")
guests=$(q "SELECT COUNT(*) FROM tt_event_guests")
log "troopers $troopers/$legacy_troopers, events $events/$legacy_events, shifts $shifts/$legacy_shifts," \
    "sign-ups $signups/$legacy_signups, guests $guests/$legacy_guests"

[ "$legacy_troopers" -gt 0 ] && [ "$legacy_events" -gt 0 ] || fail "legacy copy is empty"
[ "$troopers" -eq "$legacy_troopers" ] || fail "troopers: $troopers imported, $legacy_troopers in legacy"
#   under "one troop per day" a linked row on a day its event already has is imported as its own event
[ "$events" -ge "$legacy_events" ] && [ "$events" -le "$legacy_shifts" ] \
    || fail "events: $events imported, $legacy_events in legacy (up to $legacy_shifts with linked rows)"
#   shifts starting at the same minute are merged into one, so a few may be missing
[ "$shifts" -le "$legacy_shifts" ] && [ $((legacy_shifts - shifts)) -le "$SIGNUP_TOLERANCE" ] \
    || fail "shifts: $shifts imported, $legacy_shifts in legacy (tolerance $SIGNUP_TOLERANCE)"
[ "$guests" -eq "$legacy_guests" ] || fail "guests: $guests imported, $legacy_guests in legacy"
[ "$signups" -le "$legacy_signups" ] && [ $((legacy_signups - signups)) -le "$SIGNUP_TOLERANCE" ] \
    || fail "sign-ups: $signups imported, $legacy_signups in legacy (tolerance $SIGNUP_TOLERANCE)"
checkpoint check

#   Practice items for the testers (made-up people and events named "Practice"), after the counts
#   above, which compare the import with legacy. A failure only means no practice items this week.
#   Nobody logs in as them, so their random passwords get the cheapest hash: at the normal cost,
#   hashing 80 of them takes longer than everything else in this step.
log "seed practice items"
BCRYPT_ROUNDS=4 idle_artisan db:seed --class='Database\Seeders\MidwestGarrison\StagingPracticeSeeder' --force \
    || log "practice items failed (see above); the refresh carries on without them"

#   Home postal codes for Near me: migrate:fresh emptied the table. Copy them from the live copy
#   rather than downloading the country from GeoNames every week; download only if it has none.
#   A failure only means troopers' home postal codes don't place them this week.
log "postal codes"
if q "INSERT INTO tt_postal_codes SELECT * FROM \`$ACTIVE\`.tt_postal_codes" > /dev/null 2>&1 \
    && [ "$(q 'SELECT COUNT(*) FROM tt_postal_codes')" -gt 0 ]
then
    log "copied $(q 'SELECT COUNT(*) FROM tt_postal_codes') postal codes from $ACTIVE"
else
    idle_artisan tracker:import-postal-codes --missing \
        || log "WARNING: postal codes could not be imported; the refresh carries on without them"
fi

#   Keep people logged in across the rebuild: file sessions survive (trooper ids are identical),
#   but remember-me cookies are checked against tt_troopers.remember_token, which the rebuild
#   resets. Copy the live copy's tokens over for the same trooper id and email. A failure here
#   only means people log in again, so it never stops the refresh.
if q "SELECT 1 FROM \`$ACTIVE\`.tt_troopers LIMIT 1" > /dev/null 2>&1
then
    q "UPDATE tt_troopers n JOIN \`$ACTIVE\`.tt_troopers o ON o.id = n.id AND o.email = n.email
        SET n.remember_token = o.remember_token WHERE o.remember_token IS NOT NULL" \
        && log "kept remember-me tokens from $ACTIVE" \
        || log "could not copy remember-me tokens from $ACTIVE (people log in again)"
fi

if [ "$KEEP_LEGACY" != 1 ]
then
    #   the legacy tables are only import input; don't leave a second copy of them around
    legacy_tables=$(q "SET SESSION group_concat_max_len = 65535;
        SELECT GROUP_CONCAT(CONCAT('\`', table_name, '\`')) FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name NOT LIKE 'tt\\_%'")
    [ "$legacy_tables" = NULL ] || q "SET FOREIGN_KEY_CHECKS = 0; DROP TABLE $legacy_tables"
fi

log "switch .env to $IDLE"
(umask 077; sed "s/^DB_DATABASE=.*/DB_DATABASE=$IDLE/" .env > .env.tmp)
mv .env.tmp .env
"$PHP" artisan cache:clear --no-interaction
"$PHP" artisan queue:restart --no-interaction

#   files uploaded on staging belonged to rows that no longer exist
rm -rf storage/app/public/uploads/events storage/app/public/uploads/organizations

log "done in ${SECONDS}s: live=$IDLE"
