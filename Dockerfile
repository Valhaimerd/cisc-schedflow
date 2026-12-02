FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY tsconfig.json vite.config.ts playwright.config.ts ./
COPY lib/ lib/
COPY resources/ resources/
COPY public/ public/
RUN npm run build

FROM php:8.4-cli-alpine AS php-runtime
WORKDIR /app
RUN apk add --no-cache libpq libzip poppler-utils \
    && apk add --no-cache --virtual .php-build-deps $PHPIZE_DEPS libpq-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql zip \
    && apk del .php-build-deps \
    && printf 'upload_max_filesize=10M\npost_max_size=12M\n' > "$PHP_INI_DIR/conf.d/schedule-files.ini"

FROM php-runtime AS dependencies
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY app/ app/
RUN composer dump-autoload --no-dev --no-scripts --no-interaction \
    && composer check-platform-reqs --no-dev

FROM php-runtime
COPY artisan composer.json ./
COPY app/ app/
COPY bootstrap/ bootstrap/
COPY config/ config/
COPY routes/ routes/
COPY resources/views/ resources/views/
COPY resources/scheduling/ resources/scheduling/
COPY docs/stage1/FUNCTIONAL-SPEC.md docs/stage1/
COPY docs/stage3/README.md docs/stage3/
COPY docs/stage4/README.md docs/stage4/
COPY docs/CLASS-SCHEDULE-COVERAGE.md docs/
COPY public/ public/
COPY --from=assets /app/public/build/ public/build/
COPY --from=dependencies /app/vendor/ vendor/
RUN mkdir -p bootstrap/cache storage/app/private/tuki storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage
USER www-data
EXPOSE 8000
CMD ["sh", "-ec", "if [ -z \"${APP_KEY:-}\" ]; then APP_KEY=$(php artisan key:generate --show --no-ansi --no-interaction); export APP_KEY; fi; exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload"]
