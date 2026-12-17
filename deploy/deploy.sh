#!/usr/bin/env bash
# Deploys the app on the server. Run it as the deploy user, from anywhere:
#
#   ./deploy/deploy.sh              deploy the newest origin/main
#   ./deploy/deploy.sh <commit>     deploy (or roll back to) a specific commit
#
# Steps: back up, update the code, install dependencies, migrate, rebuild caches,
# restart the queue worker, check the site. If a step fails, the site stays in
# maintenance mode and the script tells you how to go back; fix it, then run
# `php artisan up`. See docs/deploy.md.
#
# Environment: BRANCH (default main), PHP, COMPOSER, SKIP_BACKUP=1 (not for normal use),
# CHECK_URL (default: APP_URL from .env), DEPLOY_ALLOW_NON_PRODUCTION=1 (testing only).
set -euo pipefail

# Files written here must stay writable by the web user (www-data) too.
umask 002

cd "$(dirname "$0")/.."
BRANCH="${BRANCH:-main}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
TARGET="${1:-origin/$BRANCH}"

say() { printf '\n==> %s\n' "$*"; }
die() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }
env_value() { grep -E "^$1=" .env | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

# ---- checks before anything changes ----------------------------------------------------
[ -f .env ] || die ".env is missing. Create it from the template in docs/deploy.md (step 7)."
if [ "$(env_value APP_ENV)" != "production" ] && [ "${DEPLOY_ALLOW_NON_PRODUCTION:-}" != "1" ]; then
    die "APP_ENV in .env is not 'production'."
fi
if [ "$(env_value APP_DEBUG)" = "true" ] && [ "${DEPLOY_ALLOW_NON_PRODUCTION:-}" != "1" ]; then
    die "APP_DEBUG=true in .env: turn it off in production."
fi
git diff --quiet && git diff --cached --quiet || die "Tracked files were changed on the server. Undo them first (git status)."

say "Fetching code"
git fetch --quiet origin
git rev-parse --verify --quiet "$TARGET^{commit}" >/dev/null || die "Unknown commit or branch: $TARGET"
PREVIOUS="$(git rev-parse --short HEAD)"
NEW="$(git rev-parse --short "$TARGET")"
echo "Current: $PREVIOUS   Deploying: $NEW ($TARGET)"

# A brand-new server has no vendor/ yet, so artisan cannot run: there is nothing to back up
# and no one to keep out. Skip the backup and maintenance mode for that first deploy.
FIRST_DEPLOY=0
[ -f vendor/autoload.php ] || FIRST_DEPLOY=1

# ---- from here on a failure leaves the site in maintenance mode --------------------------
failed() {
    cat >&2 <<MSG

DEPLOY FAILED. The site is in maintenance mode on purpose.
  Look at the error above, then either fix it and run this script again, or go back:
      ./deploy/deploy.sh $PREVIOUS
  A migration that already ran is NOT undone by going back. If data looks wrong, restore
  the backup taken at the start of this deploy (see docs/backup.md).
  When the site is healthy again:  $PHP artisan up
MSG
}

if [ -d storage/app/private ]; then
    # Older releases created backup folders as 0700, which the web user cannot read (Backups page 500).
    find storage/app/private -user "$(id -un)" -exec chmod g+rwX {} +
fi

if [ "$FIRST_DEPLOY" = "1" ]; then
    say "First deploy: no backup or maintenance mode needed"
elif [ "${SKIP_BACKUP:-}" = "1" ]; then
    say "Skipping the backup (SKIP_BACKUP=1)"
else
    say "Backing up the database and files"
    "$PHP" artisan backup:run --no-interaction || die "The backup failed, so nothing was changed. Fix the backup first."
fi

trap failed ERR
if [ "$FIRST_DEPLOY" = "0" ]; then
    say "Maintenance mode on"
    "$PHP" artisan down --retry=60 --no-interaction
fi

say "Updating code to $NEW"
git checkout --quiet "$BRANCH"
git reset --hard --quiet "$TARGET"

say "Installing dependencies"
"$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress

say "Publishing Filament assets"
"$PHP" artisan filament:assets --no-interaction

say "Migrating the database"
"$PHP" artisan migrate --force --no-interaction

say "Rebuilding caches"
"$PHP" artisan optimize:clear --no-interaction
"$PHP" artisan filament:optimize --no-interaction
"$PHP" artisan optimize --no-interaction

say "Telling the admins about new app updates"
"$PHP" artisan updates:announce --no-interaction

say "Restarting the queue worker (systemd starts it again)"
"$PHP" artisan queue:restart --no-interaction

say "Maintenance mode off"
"$PHP" artisan up --no-interaction
trap - ERR

# ---- check the live site --------------------------------------------------------------
URL="${CHECK_URL:-$(env_value APP_URL)}"
if [ -n "$URL" ]; then
    say "Checking $URL/up"
    if curl -fsS --max-time 20 "$URL/up" >/dev/null; then
        echo "Site is up."
    else
        echo "WARNING: $URL/up did not answer. Check the web server, PHP-FPM, and storage/logs." >&2
        exit 2
    fi
fi

say "Done: $PREVIOUS -> $NEW"
