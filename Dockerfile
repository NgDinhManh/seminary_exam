FROM node:22-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --include=dev --ignore-scripts
COPY vite.config.js tsconfig.json ./
COPY resources ./resources
RUN npm run build

FROM composer:2 AS composer

FROM php:8.5-apache-bookworm
WORKDIR /var/www/html
RUN apt-get update \
    && apt-get install -y --no-install-recommends fonts-liberation2 gosu libfreetype6-dev libjpeg62-turbo-dev libpng-dev libzip-dev poppler-utils unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd zip \
    && rm -rf /var/lib/apt/lists/* \
    && { echo 'upload_max_filesize=20M'; echo 'post_max_size=24M'; echo 'memory_limit=256M'; } > "$PHP_INI_DIR/conf.d/seminary.ini" \
    && a2enmod rewrite \
    && sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/seminary.conf \
    && a2enconf seminary \
    && mkdir -p /usr/local/share/seminary/fonts \
    && install -m 644 "$(find /usr/share/fonts -name LiberationSerif-Regular.ttf -print -quit)" /usr/local/share/seminary/fonts/times.ttf \
    && install -m 644 "$(find /usr/share/fonts -name LiberationSerif-Bold.ttf -print -quit)" /usr/local/share/seminary/fonts/timesbd.ttf

COPY composer.json composer.lock artisan ./
COPY app ./app
COPY bootstrap/app.php bootstrap/providers.php ./bootstrap/
COPY config ./config
COPY database/migrations ./database/migrations
COPY resources/views ./resources/views
COPY routes ./routes
COPY public/index.php public/.htaccess public/favicon.ico public/robots.txt ./public/
COPY --from=frontend /build/public/build ./public/build

RUN install -d -o www-data -g www-data bootstrap/cache \
    && ln -s storage/app/.env .env
RUN --mount=from=composer,source=/usr/bin/composer,target=/usr/local/bin/composer \
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

COPY --chmod=755 docker-entrypoint.sh /usr/local/bin/seminary-entrypoint
ENV APP_NAME=seminary_exam APP_ENV=production APP_DEBUG=false APP_URL=http://localhost:8287 \
    DB_CONNECTION=sqlite DB_DATABASE=/var/www/html/storage/app/database.sqlite \
    SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database \
    LOG_CHANNEL=stderr MAIL_MAILER=log PDFTOTEXT_BINARY=/usr/bin/pdftotext \
    PDF_FONT_DIRECTORY=/usr/local/share/seminary/fonts LOCAL_SETUP_KEY_FILE=/var/www/html/storage/app/.setup-key

EXPOSE 80
HEALTHCHECK --interval=15s --timeout=4s --start-period=20s \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'

ENTRYPOINT ["seminary-entrypoint"]
CMD ["apache2-foreground"]

