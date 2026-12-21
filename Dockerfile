# syntax=docker/dockerfile:1

FROM composer:2 AS vendor
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts


FROM node:22-slim AS assets
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund --include=optional

COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
COPY --from=vendor /app/vendor ./vendor

RUN npm run build


FROM php:8.4-fpm-alpine AS app
WORKDIR /var/www/html

ENV TZ=Asia/Jakarta

RUN set -eux; \
    apk add --no-cache \
        bash \
        ca-certificates \
        fcgi \
        freetype \
        icu-libs \
        libjpeg-turbo \
        libpng \
        libwebp \
        libzip \
        oniguruma \
        su-exec \
        tzdata; \
    ln -snf "/usr/share/zoneinfo/${TZ}" /etc/localtime; \
    echo "${TZ}" > /etc/timezone; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        icu-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        oniguruma-dev; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp; \
    missing_exts=""; \
    for ext in pdo_mysql bcmath pcntl exif gd intl zip opcache; do \
        if ! php -m | grep -qi "^${ext}$"; then \
            missing_exts="${missing_exts} ${ext}"; \
        fi; \
    done; \
    if [ -n "${missing_exts}" ]; then \
        docker-php-ext-install -j"$(nproc)" ${missing_exts}; \
    fi; \
    php -m | grep -qi "^pdo_mysql$"; \
    php -m | grep -qi "^pcntl$"; \
    apk del --no-network .build-deps; \
    rm -rf /var/cache/apk/* /tmp/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/99-opcache.ini
COPY docker/php/zzz-app.conf /usr/local/etc/php-fpm.d/zzz-app.conf

COPY --chown=www-data:www-data . .
COPY --from=vendor /usr/bin/composer /usr/bin/composer
COPY --from=vendor --chown=www-data:www-data /app/vendor ./vendor
COPY --from=assets --chown=www-data:www-data /app/public ./public

RUN set -eux; \
    rm -f .env .env.backup .env.production public/hot public/fonts-manifest.dev.json; \
    mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache; \
    chown -R www-data:www-data storage bootstrap/cache; \
    su-exec www-data php artisan package:discover --ansi

COPY docker/entrypoint.sh /usr/local/bin/docker-entrypoint
RUN chmod +x /usr/local/bin/docker-entrypoint

EXPOSE 9000

ENTRYPOINT ["docker-entrypoint"]
CMD ["php-fpm"]


FROM nginx:1.27-alpine AS nginx
WORKDIR /var/www/html

ENV TZ=Asia/Jakarta

RUN set -eux; \
    apk add --no-cache curl tzdata; \
    ln -snf "/usr/share/zoneinfo/${TZ}" /etc/localtime; \
    echo "${TZ}" > /etc/timezone

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public

EXPOSE 80

HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS http://127.0.0.1/up || exit 1
