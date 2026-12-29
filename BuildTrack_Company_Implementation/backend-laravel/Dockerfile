FROM composer:2 AS composer_bin
FROM php:8.3-cli-alpine
RUN apk add --no-cache oniguruma-dev libxml2-dev \
 && docker-php-ext-install pdo_mysql mbstring xml
COPY --from=composer_bin /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 8000
CMD ["sh", "-c", "php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=8000"]
