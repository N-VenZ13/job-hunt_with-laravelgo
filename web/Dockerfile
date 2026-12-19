# CSS and JS, built by Vite
FROM node:22-alpine AS assets
WORKDIR /app
# Dependencies first: this slow step is cached until the lock file changes.
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# PHP packages
FROM composer:2 AS vendor
WORKDIR /app
COPY . .
# This stage has another PHP than the one the app runs on, so checking its
# version and extensions here would say nothing.
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
    --optimize-autoloader --no-scripts --ignore-platform-reqs

# The image that runs: web server and PHP in one process
FROM dunglas/frankenphp:1-php8.4
# pcntl lets the queue worker finish its current job before it stops.
RUN install-php-extensions opcache pcntl pdo_pgsql
WORKDIR /app
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && php artisan package:discover \
    && chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy
USER www-data
# Plain HTTP on a port that needs no root.
ENV SERVER_NAME=:8000
EXPOSE 8000
