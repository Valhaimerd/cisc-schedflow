FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY tsconfig.json vite.config.ts playwright.config.ts ./
COPY lib/ lib/
COPY resources/ resources/
COPY public/ public/
RUN npm run build

FROM dunglas/frankenphp:1-php8.4-bookworm AS php-runtime
WORKDIR /app
RUN install-php-extensions pdo_pgsql zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'upload_max_filesize=10M\npost_max_size=12M\n' > "$PHP_INI_DIR/conf.d/schedule-files.ini"
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils \
    && rm -rf /var/lib/apt/lists/*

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
COPY docs/03-api/openapi.yaml docs/03-api/openapi.yaml
COPY docs/stage1/FUNCTIONAL-SPEC.md docs/stage1/
COPY docs/stage3/README.md docs/stage3/
COPY docs/stage4/README.md docs/stage4/
COPY docs/CLASS-SCHEDULE-COVERAGE.md docs/
COPY public/ public/
COPY --from=assets /app/public/build/ public/build/
COPY --from=dependencies /app/vendor/ vendor/
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY docker/start.sh /app/docker/start.sh
RUN mkdir -p bootstrap/cache storage/app/private/tuki storage/app/public \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs /config/caddy /data/caddy \
    && chown -R www-data:www-data bootstrap/cache storage /config/caddy /data/caddy
USER www-data
EXPOSE 8000
HEALTHCHECK --interval=30s --timeout=5s --start-period=8s CMD php -r 'exit(@file_get_contents("http://127.0.0.1:".(getenv("PORT") ?: "8000")."/up") === false ? 1 : 0);'
CMD ["sh", "/app/docker/start.sh"]
