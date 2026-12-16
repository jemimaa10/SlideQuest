#!/bin/sh
# Start SlideQuest in one container: migrate, then the queue worker and the web server.
# Everything that must survive a redeploy lives in $DATA_DIR (a Railway volume):
# the SQLite database, uploaded decks, and the app key if none was set.
set -e
DATA="${DATA_DIR:-/data}"
mkdir -p "$DATA/app/private" "$DATA/app/public"

if [ -z "$APP_KEY" ]; then
    [ -f "$DATA/app_key" ] || php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$DATA/app_key"
    APP_KEY="$(cat "$DATA/app_key")"
    export APP_KEY
fi

export DB_DATABASE="$DATA/database.sqlite"
touch "$DB_DATABASE"

# uploaded decks go to the volume
rm -rf /app/storage/app
ln -s "$DATA/app" /app/storage/app

cd /app
# a copy of the database before any migration touches it (kept in $DATA/app/backups)
if [ -s "$DB_DATABASE" ]; then
    php artisan slidequest:backup || true
fi
php artisan migrate --force
if [ "$SEED_DEMO" = "true" ]; then
    php artisan db:seed --force
fi
# the account with this email (or username) gets the admin page, once it exists
if [ -n "$ADMIN_EMAIL" ]; then
    php artisan slidequest:admin "$ADMIN_EMAIL" --quiet-missing
fi
php artisan config:cache
php artisan route:cache
php artisan view:cache

# the worker that turns uploaded slides into questions. Laravel's worker exits on
# purpose (a job past its timeout, too much memory, --max-time) and expects to be
# started again; without this loop every later upload would wait forever.
(
    while true; do
        php artisan queue:work --sleep=2 --tries=1 --timeout=600 --memory=200 --max-time=3600
        echo "queue worker stopped (exit $?), starting it again" >&2
        sleep 2
    done
) &
# the clock for scheduled work: the nightly database backup
php artisan schedule:work &

exec frankenphp run --config /etc/caddy/Caddyfile
