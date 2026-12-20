FROM dunglas/frankenphp:1-php8.3

RUN install-php-extensions pdo_pgsql pgsql pdo_mysql redis bcmath pcntl opcache intl zip gd

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --optimize --no-dev \
 && mkdir -p storage/framework/{cache,sessions,views} storage/logs storage/app/public bootstrap/cache \
 && chmod -R 777 storage bootstrap/cache \
 && chmod +x docker/entrypoint.sh

# Render's container drops file capabilities -> exec of the binary fails with EPERM.
# We listen on port 10000 (>1024), so the capability isn't needed.
RUN setcap -r /usr/local/bin/frankenphp || true

# Caddy serves /app/public over plain HTTP on Render's port (TLS is done by Render)
ENV SERVER_NAME=":10000" \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr
EXPOSE 10000

ENTRYPOINT ["/app/docker/entrypoint.sh"]
