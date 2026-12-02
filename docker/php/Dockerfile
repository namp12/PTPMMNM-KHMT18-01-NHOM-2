FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    libzip-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo_mysql zip gd opcache

WORKDIR /var/www/html

COPY app-php/ /var/www/html/

RUN mkdir -p /var/www/html/public/storage/uploads /var/www/html/public/storage/results \
    && chown -R www-data:www-data /var/www/html/public/storage

EXPOSE 9000
CMD ["php-fpm"]
