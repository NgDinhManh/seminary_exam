#!/bin/sh
set -eu

cd /var/www/html
install -d -o www-data -g www-data -m 0750 storage/app storage/app/private storage/app/private/fonts \
    storage/framework/cache/data storage/framework/cache/locks storage/framework/cache/print-fonts \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

if [ ! -f storage/app/.env ]; then
    umask 027
    app_key=$(php -r 'echo base64_encode(random_bytes(32));')
    printf 'APP_KEY=base64:%s\n' "$app_key" > storage/app/.env.new
    chown www-data:www-data storage/app/.env.new
    mv storage/app/.env.new storage/app/.env
fi

if [ ! -f "$LOCAL_SETUP_KEY_FILE" ]; then
    umask 027
    php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;' > "$LOCAL_SETUP_KEY_FILE.new"
    chown www-data:www-data "$LOCAL_SETUP_KEY_FILE.new"
    mv "$LOCAL_SETUP_KEY_FILE.new" "$LOCAL_SETUP_KEY_FILE"
fi

gosu www-data touch "$DB_DATABASE"
gosu www-data php artisan migrate --force --no-interaction

if [ "$1" = apache2-foreground ]; then
    gosu www-data php artisan schedule:work --no-interaction &
fi

exec docker-php-entrypoint "$@"

