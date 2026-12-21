# syntax=docker/dockerfile:1

# ==============================================================================
# Etapa 1: builder — Compilación de extensiones PHP y dependencias Composer
# ==============================================================================
FROM php:8.5-fpm-alpine AS builder

RUN apk add --no-cache \
    $PHPIZE_DEPS \
    postgresql-dev \
    libzip-dev \
    oniguruma-dev \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        pcntl \
        zip \
        mbstring

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --no-autoloader

COPY . .

RUN mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/cache/locks \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && composer dump-autoload --optimize --no-dev --no-interaction \
    && rm -f bootstrap/cache/*.php \
    && chmod -R u=rwX,g=rX,o= /var/www/html

# ==============================================================================
# Etapa 2 (opcional): testing — Herramientas dev aisladas del runtime productivo
# ==============================================================================
FROM builder AS testing

RUN composer install \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader

# ==============================================================================
# Etapa 3 (por defecto): runtime — Imagen minimalista PHP-FPM sin usuario root
# ==============================================================================
FROM php:8.5-fpm-alpine AS runtime

RUN apk add --no-cache \
    libpq \
    libzip \
    oniguruma \
    fcgi \
    && addgroup -g 10001 -S appgroup \
    && adduser -u 10001 -S -D -G appgroup -h /var/www/html -s /sbin/nologin appuser

COPY --from=builder /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=builder /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

RUN printf '%s\n' \
    'expose_php = Off' \
    'memory_limit = 256M' \
    'opcache.enable = 1' \
    'opcache.enable_cli = 0' \
    'opcache.memory_consumption = 128' \
    'opcache.interned_strings_buffer = 16' \
    'opcache.max_accelerated_files = 10000' \
    'opcache.validate_timestamps = 0' \
    > /usr/local/etc/php/conf.d/99-hardening.ini \
    && sed -i 's/^user = .*/; user = appuser/' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's/^group = .*/; group = appgroup/' /usr/local/etc/php-fpm.d/www.conf \
    && sed -i 's|^error_log = .*|error_log = /dev/stderr|' /usr/local/etc/php-fpm.d/docker.conf \
    && sed -i 's|^access.log = .*|access.log = /dev/stderr|' /usr/local/etc/php-fpm.d/docker.conf

WORKDIR /var/www/html

COPY --from=builder --chown=root:appgroup /var/www/html /var/www/html

RUN mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/cache/locks \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && printf '%s\n' \
        '#!/bin/sh' \
        'set -eu' \
        'SCRIPT_NAME=/index.php \' \
        'SCRIPT_FILENAME=/var/www/html/public/index.php \' \
        'REQUEST_URI=/api/v1/health \' \
        'DOCUMENT_ROOT=/var/www/html/public \' \
        'REQUEST_METHOD=GET \' \
        'REMOTE_ADDR=127.0.0.1 \' \
        'SERVER_PROTOCOL=HTTP/1.1 \' \
        'SERVER_NAME=localhost \' \
        'SERVER_PORT=8000 \' \
        'cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q "\"status\":\"ok\""' \
        > /usr/local/bin/php-fpm-healthcheck \
    && chmod 0755 /usr/local/bin/php-fpm-healthcheck \
    && chown -R appuser:appgroup /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 0775 /var/www/html/storage /var/www/html/bootstrap/cache

USER appuser

EXPOSE 9000

CMD ["php-fpm", "-F"]
