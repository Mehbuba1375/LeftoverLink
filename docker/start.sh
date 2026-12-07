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
    php artisan storage:link --force
fi

# Verify Apache configuration syntax before startup
apache2ctl -t

# Warn if APP_KEY is unset without generating one automatically
if [ -z "${APP_KEY:-}" ]; then
    echo "WARNING: APP_KEY is empty. Set APP_KEY in Render environment variables." >&2
fi

# Copy read-only Render Secret File into non-public runtime storage owned by www-data (0400)
# so Apache/PHP worker processes can read credentials without modifying /etc/secrets.
RUNTIME_FIREBASE_CREDENTIALS=""
RAW_FIREBASE_CREDENTIALS="${FIREBASE_CREDENTIALS:-${GOOGLE_APPLICATION_CREDENTIALS:-}}"
CLEAN_FIREBASE_CREDENTIALS="$(printf '%s' "$RAW_FIREBASE_CREDENTIALS" | sed 's/^["'\'' ]*//; s/["'\'' ]*$//')"
SECRET_SOURCE=""
if [ -n "$CLEAN_FIREBASE_CREDENTIALS" ] && [ -f "$CLEAN_FIREBASE_CREDENTIALS" ]; then
    case "$CLEAN_FIREBASE_CREDENTIALS" in
        /etc/secrets/*) SECRET_SOURCE="$CLEAN_FIREBASE_CREDENTIALS" ;;
    esac
elif [ -f "/etc/secrets/firebase-credentials.json" ]; then
    SECRET_SOURCE="/etc/secrets/firebase-credentials.json"
fi

if [ -n "$SECRET_SOURCE" ]; then
    RUNTIME_FIREBASE_CREDENTIALS="/var/www/html/storage/app/private/$(basename "$SECRET_SOURCE")"
    cp "$SECRET_SOURCE" "$RUNTIME_FIREBASE_CREDENTIALS"
    export FIREBASE_CREDENTIALS="$RUNTIME_FIREBASE_CREDENTIALS"
    echo "[start.sh] Prepared runtime Firebase credentials for www-data."
fi

# Rebuild Laravel production caches using runtime environment variables
php artisan config:clear --no-interaction
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

# Ensure Apache worker processes (www-data) can write runtime caches and logs
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

if [ -n "$RUNTIME_FIREBASE_CREDENTIALS" ] && [ -f "$RUNTIME_FIREBASE_CREDENTIALS" ]; then
    chown www-data:www-data "$RUNTIME_FIREBASE_CREDENTIALS"
    chmod 400 "$RUNTIME_FIREBASE_CREDENTIALS"
fi

exec apache2-foreground
