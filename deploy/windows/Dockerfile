FROM php:8.4-cli-bookworm AS vendor
RUN apt-get update && apt-get install -y libzip-dev libonig-dev libicu-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev unzip git && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install mbstring exif bcmath intl gd zip && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs && chmod -R ug+rwx bootstrap/cache storage
ENV COMPOSER_PROCESS_TIMEOUT=1200
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
FROM node:22-alpine AS assets
WORKDIR /app
COPY package*.json ./
RUN npm install --no-audit --no-fund --fetch-retries=5 --fetch-timeout=120000
COPY . .
RUN npm run build
FROM php:8.4-fpm-bookworm AS app
RUN apt-get update && apt-get install -y libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libonig-dev libxml2-dev libicu-dev unzip git && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd intl zip && rm -rf /var/lib/apt/lists/*
COPY deploy/windows/php-upload.ini /usr/local/etc/php/conf.d/zz-tagore-uploads.ini
RUN sed -ri \
    -e 's/^pm.max_children = .*/pm.max_children = 12/' \
    -e 's/^pm.start_servers = .*/pm.start_servers = 4/' \
    -e 's/^pm.min_spare_servers = .*/pm.min_spare_servers = 3/' \
    -e 's/^pm.max_spare_servers = .*/pm.max_spare_servers = 8/' \
    -e 's/^;?pm.max_requests = .*/pm.max_requests = 500/' \
    -e 's/^;?clear_env = .*/clear_env = no/' \
    /usr/local/etc/php-fpm.d/www.conf \
    && php-fpm -tt
WORKDIR /var/www/html
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/js ./public/js
COPY --from=assets /app/public/css ./public/css
RUN mkdir -p bootstrap/cache storage/framework/cache storage/framework/sessions storage/framework/views storage/logs && chown -R www-data:www-data storage bootstrap/cache && chmod -R ug+rwx storage bootstrap/cache
CMD ["php-fpm"]
FROM nginx:1.27-alpine AS web
COPY --from=assets /app/public /var/www/html/public
RUN mkdir -p /var/www/html/storage/app/public \
    && rm -rf /var/www/html/public/storage \
    && ln -s /var/www/html/storage/app/public /var/www/html/public/storage
