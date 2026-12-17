#!/bin/sh
set -eu
export VALEVOIR_CONTAINER=true APP_ENV=production APP_DEBUG=false SESSION_DRIVER=database SESSION_ENCRYPT=true SESSION_SECURE_COOKIE=true CACHE_STORE=database QUEUE_CONNECTION=sync LOG_CHANNEL=stderr DB_CONNECTION=mysql MAIL_MAILER=smtp
php deploy/check.php
case ${1:-serve} in
    plan) exec php artisan migrate --pretend --force --no-interaction ;;
    migrate) php artisan migrate --force --no-interaction && exec php artisan migrate:status ;;
    serve) exec apache2-foreground ;;
    *) exit 2 ;;
esac
