# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# app: PHP-FPM running Laravel. The same image runs the queue worker.
# ---------------------------------------------------------------------------
FROM php:8.3-fpm-bookworm AS app

# poppler-utils = pdftotext (reads PDFs). libpq-dev = Postgres client library.
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils libpq-dev unzip git \
    && docker-php-ext-install pdo_pgsql pgsql opcache pcntl \
    && apt-get purge -y --auto-remove \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

# Install dependencies first so Docker can cache this layer between code changes.
# Build with --build-arg COMPOSER_DEV=1 to include test tools (phpunit) in the image.
ARG COMPOSER_DEV=0
COPY composer.json composer.lock ./
RUN if [ "$COMPOSER_DEV" = "1" ]; then FLAGS=""; else FLAGS="--no-dev"; fi \
    && composer install $FLAGS --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN if [ "$COMPOSER_DEV" = "1" ]; then FLAGS=""; else FLAGS="--no-dev"; fi \
    && composer dump-autoload $FLAGS --optimize --no-interaction \
    && php artisan package:discover --ansi \
    && mkdir -p storage/app/private/uploads storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/entrypoint.sh

USER www-data

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# web: nginx in front of PHP-FPM. Only needs the public/ folder.
# ---------------------------------------------------------------------------
FROM nginx:1.27-alpine AS web

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
