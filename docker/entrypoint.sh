#!/usr/bin/env bash
set -euo pipefail

export PORT="${PORT:-10000}"

# Bind Apache dynamically to Render's $PORT on all interfaces
printf "Listen 0.0.0.0:%s\n" "$PORT" > /etc/apache2/ports.conf

# Ensure runtime writable directories exist with proper ownership
mkdir -p \
    /var/www/html/storage/app/private/livewire-tmp \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Optimize Laravel caches at runtime once Render environment variables are present
# Note: Do NOT run `php artisan migrate --force` automatically on container start.
php /var/www/html/artisan config:cache
php /var/www/html/artisan route:cache
php /var/www/html/artisan view:cache

exec apache2-foreground
