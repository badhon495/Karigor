FROM serversideup/php:8.5-fpm-nginx

# Migrations and Laravel caches run when the container starts. The image waits for the database first.
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    AUTORUN_ENABLED=true \
    PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up \
    NGINX_HTTP_PORT=10000

COPY --chmod=755 docker/60-karigor.sh /etc/entrypoint.d/60-karigor.sh
COPY --chown=www-data:www-data . .

RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader

EXPOSE 10000
