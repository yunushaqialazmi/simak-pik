FROM php:8.2-apache

ENV PORT=80

# Aktifkan ekstensi MySQLi dan mod_rewrite
RUN docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite

# Salin seluruh kode aplikasi ke web root Apache
COPY . /var/www/html/

# Pastikan folder uploads bisa ditulis oleh Apache
RUN mkdir -p /var/www/html/uploads \
    && chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Gunakan sintaks ${PORT} milik Apache (bukan shell ${PORT:-80})
RUN sed -i 's/Listen 80/Listen ${PORT}/g' /etc/apache2/ports.conf \
    && sed -i 's/:80>/:${PORT}>/g' /etc/apache2/sites-available/000-default.conf

EXPOSE 80