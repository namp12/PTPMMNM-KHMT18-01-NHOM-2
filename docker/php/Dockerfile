FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
    libzip-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) pdo_mysql zip gd opcache

RUN { \
    echo "expose_php = Off"; \
    echo "display_errors = Off"; \
    echo "display_startup_errors = Off"; \
    echo "log_errors = On"; \
    echo "allow_url_fopen = Off"; \
    echo "allow_url_include = Off"; \
    echo "session.use_strict_mode = 1"; \
    echo "session.use_only_cookies = 1"; \
    echo "session.cookie_httponly = 1"; \
    echo "session.cookie_samesite = Lax"; \
    echo "upload_max_filesize = 10M"; \
    echo "post_max_size = 12M"; \
} > /usr/local/etc/php/conf.d/zz-security.ini

WORKDIR /var/www/html

COPY app-php/ /var/www/html/

RUN mkdir -p /var/www/html/public/storage/uploads /var/www/html/public/storage/results /var/www/html/storage/security \
    && chown -R www-data:www-data /var/www/html/public/storage /var/www/html/storage \
    && chmod 700 /var/www/html/storage/security

EXPOSE 9000
CMD ["php-fpm"]
