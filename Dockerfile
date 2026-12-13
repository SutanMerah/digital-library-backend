# syntax=docker/dockerfile:1
FROM php:8.5-apache

# Install CA certificates for TLS verification (TiDB Cloud, Cloudflare R2, Firebase)
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates git unzip \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Install required PHP extensions for Laravel 13, Filament 5, TiDB (MySQL), R2, and Firebase
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions \
    pdo_mysql \
    intl \
    zip \
    gd \
    bcmath \
    sodium \
    mbstring \
    curl \
    xml \
    fileinfo \
    opcache

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Copy Composer binary
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copy PHP and Apache configurations
COPY docker/php.ini /usr/local/etc/php/conf.d/99-digital-library.ini
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/mpm_prefork.conf /etc/apache2/mods-available/mpm_prefork.conf

WORKDIR /var/www/html

# Install production PHP dependencies from composer.lock (without running scripts before app code exists)
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --no-autoloader

# Copy application source (secrets and local artifacts excluded via .dockerignore)
COPY . .

# Generate optimized autoloader, discover packages, and publish Filament 5 assets
RUN mkdir -p \
        storage/app/private/livewire-tmp \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && rm -f bootstrap/cache/*.php \
    && composer dump-autoload --no-dev --optimize --no-interaction --no-scripts \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Copy entrypoint script
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENV PORT=10000
EXPOSE 10000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
