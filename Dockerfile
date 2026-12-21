FROM php:8.2-apache

# Aktifkan ekstensi MySQLi, PDO MySQL, dan mod_rewrite
RUN docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite

# Salin seluruh kode aplikasi ke web root Apache
COPY . /var/www/html/

# Pastikan folder uploads bisa ditulis oleh Apache
RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Saat container start, sesuaikan port Apache dengan $PORT dari Railway (fallback 80)
CMD ["sh", "-c", "PORT=${PORT:-80}; sed -ri \"s/^Listen .*/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -ri \"s/<VirtualHost \\*:[0-9]+>/<VirtualHost *:${PORT}>/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]