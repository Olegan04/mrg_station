FROM php:8.2-cli-alpine

# pdo_sqlite и curl встроены в php-cli образ; включаем opcache для скорости
RUN docker-php-ext-install opcache

WORKDIR /var/www/html

COPY . /var/www/html

# точка входа: встроенный PHP-сервер на 8080
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
