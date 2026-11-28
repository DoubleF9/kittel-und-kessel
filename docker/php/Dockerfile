# Lokale Entwicklung: Apache + PHP wie beim Hetzner-Webhosting (.htaccess aktiv).
FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && { echo 'date.timezone=Europe/Berlin'; echo 'log_errors=On'; echo 'error_log=/dev/stderr'; } > /usr/local/etc/php/conf.d/kk.ini
