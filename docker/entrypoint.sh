#!/bin/sh
# Runs before php-fpm (app) and before queue:work (worker).
set -e

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is empty. Run: make key   (or see README > Docker) and restart." >&2
    exit 1
fi

# Wait for Postgres (compose also waits for its healthcheck; this covers restarts).
tries=0
until php -r 'new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"));' >/dev/null 2>&1; do
    tries=$((tries + 1))
    if [ "$tries" -ge 30 ]; then
        echo "Could not reach Postgres at $DB_HOST:$DB_PORT after 60s." >&2
        exit 1
    fi
    sleep 2
done

# Only the app container migrates, so app and worker don't race each other.
if [ "$RUN_MIGRATIONS" = "true" ]; then
    php artisan migrate --force
fi

# Cache config, routes and views for speed. Env changes need a restart: docker compose up -d
php artisan optimize >/dev/null

exec "$@"
