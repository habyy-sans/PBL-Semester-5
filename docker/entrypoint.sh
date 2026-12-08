#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    printf '%s\n' 'APP_KEY is required. Set it in .env before starting the application.' >&2
    exit 1
fi

php artisan config:cache
php artisan view:cache

exec "$@"
