# Bukla app image (Faz 9): one image for web, queue worker and scheduler (deploy/app/compose.yml).
# PHP-FPM + nginx, no persistent DB connections (Faz 1 M1).

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY . .
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM serversideup/php:8.4-fpm-nginx

USER root
# pdo_pgsql and zip ship with the image; Filament needs intl, money/exports bcmath, images gd/exif.
RUN install-php-extensions intl bcmath gd exif

ENV PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up

COPY --chown=www-data:www-data . /var/www/html
COPY --chown=www-data:www-data --from=vendor /app/vendor /var/www/html/vendor
COPY --chown=www-data:www-data --from=assets /app/public/build /var/www/html/public/build
COPY deploy/app/entrypoint.d/ /etc/entrypoint.d/

USER www-data
# composer ran with --no-scripts: discover packages and publish Filament's git-ignored assets here.
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover \
    && php artisan filament:assets
