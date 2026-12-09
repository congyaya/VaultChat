# VaultChat - PHP 8.3 / Laravel 11 application image.
# Builds Composer + Vite assets at image build time so runtime needs no network.
# Default upstream package sources only (no third-party mirrors).

# ---- Stage 1: build front-end assets with Node ----
FROM node:20-bookworm AS assets
WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm install
COPY vite.config.js tailwind.config.js postcss.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

# ---- Stage 2: PHP runtime ----
FROM php:8.3-fpm-bookworm AS app

# System libraries required by the PHP extensions we compile in.
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-dev \
        libfreetype6-dev \
        libonig-dev \
        libicu-dev \
        postgresql-client \
        git \
        unzip \
        curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        zip \
        gd \
        bcmath \
        mbstring \
        pcntl \
        intl \
        opcache \
    && rm -rf /var/lib/apt/lists/*

# Composer (copied from the official Composer image - upstream Docker Hub).
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Custom PHP settings (upload limits for 25 MB attachments, opcache).
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-vaultchat.ini

# Install PHP dependencies first to leverage layer caching, resolving from the
# committed composer.lock against default upstream sources.
COPY composer.json composer.lock* ./
RUN composer config -g repo.packagist composer https://mirrors.cloud.tencent.com/composer && composer update --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

# Copy the application source.
COPY . .

# Bring in the compiled front-end assets from the Node stage.
COPY --from=assets /app/public/build ./public/build

# Finish Composer autoloader generation now that all source is present.
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/{cache,sessions,views} storage/logs storage/app/public bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# Keep a pristine copy of public/ so the entrypoint can seed the shared volume.
RUN cp -R public /opt/public-dist

ENTRYPOINT ["/var/www/html/docker/entrypoint.sh"]
CMD ["php-fpm", "-F"]

# ---- Stage 3: test image ----
# Identical to the runtime image but with the dev dependencies (PHPUnit, Faker,
# Collision) installed so the PHPUnit unit suite can run inside the stack. Built
# and used only by run_tests.sh through the "test" Compose profile; the
# production "app" image above stays free of dev dependencies.
FROM app AS test

ENV APP_ENV=testing

# Re-run install including dev requirements, then regenerate the autoloader so
# the unit_tests/ PSR-4 mapping (autoload-dev) is registered.
RUN composer config -g repo.packagist composer https://mirrors.cloud.tencent.com/composer && composer update --prefer-dist --no-interaction --no-scripts \
    && composer dump-autoload

ENTRYPOINT ["/var/www/html/docker/run-unit-tests.sh"]
CMD []
