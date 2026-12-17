#!/bin/sh
set -eu
export VALEVOIR_CONTAINER=true APP_ENV=production APP_DEBUG=false SESSION_DRIVER=database SESSION_ENCRYPT=true SESSION_SECURE_COOKIE=true CACHE_STORE=database QUEUE_CONNECTION=sync LOG_CHANNEL=stderr MAIL_MAILER=smtp
export DB_URL="${DATABASE_URL:-${DB_URL:-}}"
case ${1:-serve} in
    plan|migrate)
        if [ -n "${DATABASE_URL_UNPOOLED:-}" ]; then
            export DB_URL="$DATABASE_URL_UNPOOLED"
        fi
        case "$DB_URL" in
            *-pooler.*) echo 'Direct DATABASE_URL_UNPOOLED required for migrations' >&2; exit 1 ;;
        esac ;;
esac
case "$DB_URL" in
    postgres://*|postgresql://*|pgsql://*) export DB_CONNECTION=pgsql DB_SSLMODE=require ;;
    mysql://*|"") export DB_CONNECTION=mysql ;;
    *) echo "Unsupported managed database scheme" >&2; exit 1 ;;
esac
php deploy/check.php
case ${1:-serve} in
    plan) exec php artisan migrate --pretend --force --no-interaction ;;
    migrate) php artisan migrate --force --no-interaction && exec php artisan migrate:status ;;
    serve) exec apache2-foreground ;;
    *) exit 2 ;;
esac
