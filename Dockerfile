FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite

COPY . /var/www/html/

RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

CMD ["sh", "-c", "TARGET_PORT=${PORT:-80}; sed -ri \"s/^Listen .*/Listen ${TARGET_PORT}/\" /etc/apache2/ports.conf && sed -ri \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${TARGET_PORT}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]