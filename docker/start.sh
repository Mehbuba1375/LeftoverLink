#!/bin/sh
set -eu

cd /var/www/html

PORT="${PORT:-10000}"

# Validate PORT is numeric
case "$PORT" in
    ''|*[!0-9]*)
        echo "ERROR: Invalid PORT value: '$PORT'" >&2
        exit 1
        ;;
esac

# Bind Apache dynamically to 0.0.0.0:$PORT for Render
printf "Listen 0.0.0.0:%s\n" "$PORT" > /etc/apache2/ports.conf
sed "s/__PORT__/${PORT}/g" /etc/apache2/sites-available/000-default.conf.template > /etc/apache2/sites-available/000-default.conf
ln -sfn /etc/apache2/sites-available/000-default.conf /etc/apache2/sites-enabled/000-default.conf

# Ensure Laravel runtime directories exist
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/testing \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

# Ensure public/storage symlink exists cleanly
if [ ! -L public/storage ]; then
    rm -rf public/storage
    php artisan storage:link --relative --force
fi

# Verify Apache configuration syntax before startup
apache2ctl -t

# Warn if APP_KEY is unset without generating one automatically
if [ -z "${APP_KEY:-}" ]; then
    echo "WARNING: APP_KEY is empty. Set APP_KEY in Render environment variables." >&2
fi

# Rebuild Laravel production caches using runtime environment variables
php artisan config:clear --no-interaction
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

# Ensure Apache worker processes (www-data) can write runtime caches and logs
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

exec apache2-foreground
