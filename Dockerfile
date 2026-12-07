# syntax=docker/dockerfile:1

# Stage 1: Build Vite frontend assets cleanly using Node 22 (required by Vite 7)
FROM node:22-alpine AS frontend-build

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# Stage 2: Production PHP 8.2 + Apache runtime for Render Web Service
FROM php:8.2-apache AS runtime

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MEMORY_LIMIT=-1

WORKDIR /var/www/html

# Install runtime dependencies, TiDB TLS CA bundle, and required PHP extensions
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        exif \
        gd \
        opcache \
        pcntl \
        pdo_mysql \
        zip \
    && a2enmod rewrite headers \
    && update-ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Production PHP configuration (upload sizes >= 5MB food image rule, stderr logs, env vars, opcache)
RUN { \
        echo "expose_php = Off"; \
        echo "display_errors = Off"; \
        echo "display_startup_errors = Off"; \
        echo "log_errors = On"; \
        echo "error_log = /dev/stderr"; \
        echo "variables_order = \"EGPCS\""; \
        echo "memory_limit = 256M"; \
        echo "upload_max_filesize = 10M"; \
        echo "post_max_size = 12M"; \
        echo "max_execution_time = 60"; \
        echo "opcache.enable = 1"; \
        echo "opcache.memory_consumption = 128"; \
        echo "opcache.interned_strings_buffer = 16"; \
        echo "opcache.max_accelerated_files = 10000"; \
        echo "opcache.validate_timestamps = 0"; \
    } > /usr/local/etc/php/conf.d/99-leftoverlink-production.ini

# Copy Composer binary from official image
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Install production PHP dependencies from lockfile (cached layer)
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

# Copy application source and compiled Vite assets
COPY . .
COPY --from=frontend-build /app/public/build ./public/build

# Prepare Laravel directories, optimized autoloader, package discovery, and storage symlink
RUN mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && php artisan package:discover --ansi \
    && rm -rf public/storage \
    && php artisan storage:link --relative --force \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Configure Apache virtual host template and Render startup entrypoint
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf.template
COPY docker/start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /etc/apache2/sites-available/000-default.conf.template /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh

EXPOSE 10000

CMD ["/usr/local/bin/start.sh"]
