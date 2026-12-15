# Image for local development with Docker Compose.
# Every image is pinned to a version so a build today and a build next month
# give the same result.
FROM composer:2.11.3 AS composer

FROM php:8.4-fpm-alpine3.24

# Runtime libraries stay; the build tools are removed once the PHP
# extensions are compiled. pdo and mbstring are already in the base image.
RUN apk add --no-cache libpq libzip icu-libs unzip git \
    && apk add --no-cache --virtual .build-deps \
        postgresql-dev libzip-dev icu-dev linux-headers $PHPIZE_DEPS \
    && docker-php-ext-install pdo_pgsql zip pcntl bcmath intl \
    && pecl install redis-6.2.0 \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=composer /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install the PHP packages first, so this slow step is cached until
# composer.json or composer.lock change.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize \
    && chown -R www-data:www-data storage bootstrap/cache
