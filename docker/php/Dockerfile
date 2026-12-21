# syntax=docker/dockerfile:1

FROM php:8.4.28-fpm-alpine AS php-base

ENV TZ=UTC

RUN apk upgrade --no-cache \
    && apk add --no-cache \
        fcgi \
        icu-libs \
        libzip \
        tzdata \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        linux-headers \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del --no-network .build-deps \
    && rm -rf /tmp/pear \
    && php -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'

FROM php-base AS composer-deps

COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./

RUN composer install --no-dev --prefer-dist --no-scripts --no-interaction --optimize-autoloader

FROM php-base AS node-base

RUN apk add --no-cache libstdc++

COPY --from=node:24.23.0-alpine /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24.23.0-alpine /usr/local/lib/node_modules /usr/local/lib/node_modules

RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && node -v \
    && npm -v

FROM node-base AS node-build

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci

COPY --from=composer-deps /app/vendor ./vendor
COPY artisan composer.json vite.config.ts tsconfig.json ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY public ./public
COPY resources ./resources
COPY routes ./routes

RUN mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views \
    && CACHE_STORE=array SESSION_DRIVER=array SESSION_ENCRYPT=false npm run build

FROM php-base AS runtime

ARG UID=10001
ARG GID=10001

RUN addgroup -g "${GID}" app && adduser -u "${UID}" -G app -D app

WORKDIR /var/www/html

COPY --chown=app:app artisan composer.json composer.lock ./
COPY --chown=app:app app ./app
COPY --chown=app:app bootstrap ./bootstrap
COPY --chown=app:app config ./config
COPY --chown=app:app database ./database
COPY --chown=app:app public ./public
COPY --chown=app:app resources ./resources
COPY --chown=app:app routes ./routes
COPY --chown=app:app storage ./storage

COPY --from=composer-deps --chown=app:app /app/vendor ./vendor
COPY --from=node-build --chown=app:app /app/public/build ./public/build

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-richie-cinema.ini
COPY docker/php/zz-fpm.conf /usr/local/etc/php-fpm.d/zz-richie-cinema.conf
COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN mkdir -p \
        bootstrap/cache \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && chown -R app:app bootstrap/cache storage

USER app
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

FROM php-base AS dev

ARG UID=1000
ARG GID=1000

COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/zz-richie-cinema.ini
COPY docker/php/zz-fpm.conf /usr/local/etc/php-fpm.d/zz-richie-cinema.conf
COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN EXISTING_GROUP="$(getent group "${GID}" | cut -d: -f1 || true)" \
    && if [ -z "${EXISTING_GROUP}" ]; then addgroup -g "${GID}" dev && EXISTING_GROUP=dev; fi \
    && if ! getent passwd "${UID}" >/dev/null 2>&1; then adduser -u "${UID}" -G "${EXISTING_GROUP}" -D dev; fi

WORKDIR /var/www/html
USER ${UID}:${GID}
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
