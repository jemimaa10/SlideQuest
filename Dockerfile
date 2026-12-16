# SlideQuest website for Railway (or any Docker host).
# FrankenPHP serves Laravel and the browser game; the queue worker that writes
# the questions runs in the same container (see deploy/start.sh).
FROM dunglas/frankenphp:1-php8.3-bookworm

RUN install-php-extensions zip intl opcache pdo_sqlite pcntl

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# dependencies first, so they are cached between builds
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY backend/ ./
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi

COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-slidequest.ini
COPY deploy/Caddyfile /etc/caddy/Caddyfile
COPY deploy/start.sh /usr/local/bin/start-slidequest
RUN chmod +x /usr/local/bin/start-slidequest

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    QUEUE_CONNECTION=database \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    DATA_DIR=/data

CMD ["start-slidequest"]
