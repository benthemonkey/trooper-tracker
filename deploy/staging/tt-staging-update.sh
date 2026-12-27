#!/bin/bash
#
# Update the staging site to the latest mwg/staging: pull, composer install, swap in a new
# front-end build, migrate the live staging DB, clear caches, restart the queue.
#
#   tt-staging-update.sh [BUILD.tar.gz] [--refresh]
#
# BUILD.tar.gz is a tarball of public/build made locally (the server has no Node; the Midwest
# workspace's deploy-staging.sh builds, uploads and runs this). Without it the current build stays,
# with a warning when the front end changed since it was built. --refresh also rebuilds the data
# now rather than at the weekly run, and skips migrating the live DB, which it replaces. If that
# refresh fails, the new code is left running on the unmigrated DB until a refresh succeeds.
# TT_NO_PULL=1 deploys whatever is checked out, e.g. after
# `git checkout <sha>` to roll back.
#
set -Eeuo pipefail

REPO_DIR="${TT_REPO_DIR:-$HOME/trooper-tracker}"
if [ -z "${TT_PHP:-}" ] && [ -x /usr/local/php84/bin/php ]
then
    TT_PHP=/usr/local/php84/bin/php
fi
PHP="${TT_PHP:-php}"
export TT_PHP="$PHP"
COMPOSER="${TT_COMPOSER:-$HOME/bin/composer.phar}"
# Same lock as tt-staging-refresh.sh: never update code under a running rebuild
LOCK_FILE="${TT_LOCK_FILE:-$HOME/.tt-staging-refresh.lock}"
DB_PATTERN="${TT_DB_PATTERN:-^mwg_tt_test_[ab]$}"
NO_PULL="${TT_NO_PULL:-0}"
# Paths that feed the Vite build (all of resources/, which is simpler than listing its front-end folders)
FRONT_END_PATHS=(tracker-app/resources tracker-app/package.json tracker-app/package-lock.json tracker-app/vite.config.js)

# Each message names a step; the time the one before it took goes on its own line first
STEP_AT=""
say()
{
    [ -z "$STEP_AT" ] || printf '    took %ss\n' "$((SECONDS - STEP_AT))"
    STEP_AT=$SECONDS
    printf '==> %s\n' "$*"
}
die() { printf 'tt-staging-update failed: %s\n' "$*" >&2; exit 1; }

# Sentry is on where .env has a DSN, Ask where it has an Anthropic key: the server, not the local
# rehearsal (tt-staging-refresh.sh turns them on in each rebuilt copy). Run from tracker-app.
wants_sentry() { grep -qE "^SENTRY_(BROWSER_)?DSN=[\"']?[^\"' ]" .env; }
wants_ask() { grep -qE "^ANTHROPIC_API_KEY=[\"']?[^\"' ]" .env; }
wants_analytics() { grep -qE "^(POSTHOG_KEY|CLARITY_PROJECT_ID)=[\"']?[^\"' ]" .env; }

# Whether visits are being recorded, judged by the page visitors get: nothing else shows when
# analytics is off. Only a warning, never a failed deploy.
check_analytics()
{
    local url page
    wants_analytics \
        || say "WARNING: .env has no POSTHOG_KEY or CLARITY_PROJECT_ID, so every refresh turns analytics off"
    url=$(grep -E '^APP_URL=' .env | tail -n 1 | cut -d= -f2- | tr -d "\"'") || true
    page=$(curl -fsSL --max-time 30 "$url") || { say "WARNING: could not load $url to check analytics"; return 0; }
    if grep -qE 'posthog\.init|clarity\.ms' <<< "$page"
    then
        say "analytics is on"
    else
        say "WARNING: analytics is OFF: $url loads neither PostHog nor Clarity (see Admin > Plugins)"
    fi
}

# The app's packages plus those of the Sentry and Ask plugins, with upstream's deploy tooling
# (bin/plugin-packages.sh, as deploy.sh uses it): turn the plugins on in the live DB, where they
# wait until their packages are installed, save what enabled plugins need, install it all in one
# Composer run (core packages held at composer.lock), then turn on what was waiting. If the
# What decides which packages get installed, and what is in vendor/ now, as one hash
packages_fingerprint()
{
    {
        "$PHP" -r 'echo PHP_VERSION, "\n";'
        sha256sum composer.json composer.lock composer.plugins.json composer.plugins.lock \
            bin/plugin-composer bin/plugin-packages.sh app/Plugins/Deploy/ManagedComposerFile.php \
            "$PLUGIN_DEPLOY_DIR/requirements.json" vendor/composer/installed.json "$COMPOSER" 2>/dev/null || true
    } | sha256sum | cut -d' ' -f1
}

# Rebuild the class map for this release's own classes; its scripts also rediscover packages
rebuild_autoloader()
{
    local file=composer.json
    [ ! -f composer.plugins.json ] || file=composer.plugins.json
    COMPOSER="$file" "$PHP" "$COMPOSER_BIN" dump-autoload --optimize --no-dev --no-interaction \
        >"$PLUGIN_DEPLOY_DIR/autoload.log" 2>&1
}

# plugin packages can't be installed, the site still deploys without them.
#
# That Composer run is a "composer update", minutes long on DreamHost even when nothing changed, so
# it is skipped while everything that decides what it installs is as the last clean install left it.
# To force it, delete tracker-app/storage/app/plugin-deploy/staging-installed.sha256.
install_with_plugins()
{
    local PLUGIN_DEPLOY_DIR="$PWD/storage/app/plugin-deploy" COMPOSER_BIN="$COMPOSER"
    mkdir -p "$PLUGIN_DEPLOY_DIR"
    export COMPOSER_MEMORY_LIMIT=1G

    say "plugin packages: enable sentry and ask where configured, list what plugins need"
    "$PHP" artisan config:clear --no-interaction
    { ! wants_sentry || "$PHP" artisan plugins:enable sentry --no-interaction; } \
        && { ! wants_ask || "$PHP" artisan plugins:enable assistant --no-interaction; } \
        && "$PHP" artisan plugins:packages --write --no-interaction \
        || say "WARNING: could not update the plugin package list; using the saved one"

    local stamp="$PLUGIN_DEPLOY_DIR/staging-installed.sha256"
    if [ -f vendor/autoload.php ] && [ -f "$stamp" ] && [ "$(cat "$stamp")" = "$(packages_fingerprint)" ]
    then
        say "packages unchanged: rebuild the autoloader only"
        if rebuild_autoloader
        then
            say "turn on plugins that were waiting"
            "$PHP" artisan plugins:reconcile --no-interaction
            return
        fi
        say "WARNING: that failed (see $PLUGIN_DEPLOY_DIR/autoload.log); installing in full"
    fi

    say "composer: install the app's and plugins' packages"
    rm -f "$stamp"
    # shellcheck source=../../tracker-app/bin/plugin-packages.sh
    . bin/plugin-packages.sh
    backup_plugin_packages
    if ! install_packages
    then
        say "WARNING: plugin packages failed (see $PLUGIN_COMPOSER_LOG); installing without them"
        rm -f composer.plugins.json composer.plugins.lock
        "$PHP" -d memory_limit=1G "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress
    elif cmp -s "$PLUGIN_REQUIREMENTS" "$PLUGIN_REQUIREMENTS_INSTALLED" \
        && grep -q '"mode":"current"' "$PLUGIN_DEPLOY_DIR/composer-result.json"
    then
        # Only what was asked for: after falling back to an older set, the next deploy tries again
        packages_fingerprint > "$stamp"
    fi

    say "turn on plugins that were waiting"
    "$PHP" artisan plugins:reconcile --no-interaction
}

# All in a function: bash reads a script as it runs, and the git pull below can rewrite this file
main()
{
    local build="" refresh=0 arg

    for arg in "$@"
    do
        case "$arg" in
            --refresh) refresh=1 ;;
            -*) die "unknown option $arg" ;;
            *) build="$arg" ;;
        esac
    done

    if [ -n "$build" ]
    then
        [ -f "$build" ] || die "no build tarball at $build"
    fi

    exec 9>"$LOCK_FILE"
    flock -n 9 || die "a refresh or update is running"

    cd "$REPO_DIR"

    if [ "$NO_PULL" != 1 ]
    then
        say "git pull"
        git pull --ff-only -q
    fi

    say "at $(git log -1 --format='%h %s')"

    cd tracker-app

    local db
    db=$(grep -E '^DB_DATABASE=' .env | tail -n 1 | cut -d= -f2- | tr -d "\"'")
    [[ "$db" =~ $DB_PATTERN ]] || die ".env DB_DATABASE ($db) does not match $DB_PATTERN"

    if wants_sentry || wants_ask
    then
        install_with_plugins
    else
        say "composer install"
        rm -f composer.plugins.json composer.plugins.lock
        "$PHP" -d memory_limit=1G "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress
    fi

    if [ -n "$build" ]
    then
        say "front-end build"
        local unpacked
        unpacked=$(mktemp -d storage/framework/build-XXXXXX)
        tar xzf "$build" -C "$unpacked"
        [ -f "$unpacked/build/manifest.json" ] || die "$build has no build/manifest.json"
        rm -rf public/build.old
        if [ -d public/build ]
        then
            mv public/build public/build.old
        fi
        mv "$unpacked/build" public/build
        rm -rf public/build.old "$unpacked" "$build"
    fi

    local built
    built=$(cat public/build/.commit 2>/dev/null || true)
    if [ -z "$built" ]
    then
        say "WARNING: the front-end build has no commit stamp; can't tell whether it is current"
    elif ! git -C "$REPO_DIR" diff --quiet "$built" HEAD -- "${FRONT_END_PATHS[@]}" 2>/dev/null
    then
        say "WARNING: the front end changed since the build (${built:0:8}); upload a new one"
    fi

    # The refresh builds a new copy from scratch, so migrating this one is wasted work, and a
    # migration that refuses to run on old data would stop the deploy before the refresh starts.
    if [ "$refresh" = 1 ]
    then
        say "skip migrating $db: the refresh replaces it"
    else
        say "migrate $db"
        "$PHP" artisan config:clear --no-interaction
        "$PHP" artisan migrate --force --no-interaction
    fi

    # Midwest's form for troops the tracker doesn't have (pre-tracker and other garrisons). Its
    # state lives in the database, so turn it on each time; turning it on again changes nothing.
    if [ "$refresh" != 1 ]
    then
        say "enable outside-troops plugin"
        "$PHP" artisan plugins:enable outside-troops --no-interaction             || say "WARNING: could not enable the outside-troops plugin"
        if wants_analytics
        then
            say "enable analytics plugin"
            "$PHP" artisan plugins:enable analytics --no-interaction \
                || say "WARNING: could not enable the analytics plugin"
        fi
    fi

    say "clear caches, restart queue"
    "$PHP" artisan optimize:clear --no-interaction
    # Cached routes save every request from loading and registering the route files: about half
    # the time of a small request such as the trooper search, measured locally. Enabling or
    # disabling a plugin rebuilds the cache (PluginManager::stateChanged). Never cache config
    # here: the refresh's A/B database switch relies on .env and env vars being read live.
    "$PHP" artisan route:cache --no-interaction
    "$PHP" artisan queue:restart --no-interaction
    # What /status reports
    "$PHP" artisan tracker:stamp-deployment "$(git -C "$REPO_DIR" rev-parse HEAD)" --no-interaction

    # Home postal codes for Near me, as tracker-app/deploy.sh does: only if they aren't in yet, after
    # the site is back up. With --refresh this copy wasn't migrated; the refresh brings them over.
    if [ "$refresh" != 1 ]
    then
        say "import postal codes (if missing)"
        "$PHP" artisan tracker:import-postal-codes --missing --no-interaction \
            || say "WARNING: postal codes could not be imported. Run: php artisan tracker:import-postal-codes"
    fi

    if [ "$refresh" = 1 ]
    then
        flock -u 9
        say "refresh data (log: ~/tt-staging-logs/tt-staging-refresh.log)"
        TT_APP_DIR="$REPO_DIR/tracker-app" "$REPO_DIR/deploy/staging/tt-staging-refresh.sh"
        # This run's steps and how long each took
        sed -n '/^[0-9-]* [0-9:]* start: /h; /^[0-9-]* [0-9:]* start: /!H; ${x;p;}' \
            "${TT_LOG_FILE:-$HOME/tt-staging-logs/tt-staging-refresh.log}" \
            | grep -aE '^([0-9]{4}-[0-9]{2}-[0-9]{2} |    took )' | sed 's/^/    /' || true
    fi

    check_analytics

    say "done in ${SECONDS}s"
}

main "$@"
exit
