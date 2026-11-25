#!/bin/sh
# Production refuses to start with a missing or placeholder setting (Faz 9).
# Runs before 50-laravel-automations.sh, so no migration starts on a bad config.
[ "$APP_ENV" = "production" ] || exit 0
php /var/www/html/artisan bukla:preflight || exit 1
