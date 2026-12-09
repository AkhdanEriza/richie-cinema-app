#!/bin/sh
set -eu

if [ "${APP_ENV:-}" = "production" ] && [ "${1:-}" = "php-fpm" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
fi

exec "$@"
