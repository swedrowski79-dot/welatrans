FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php-uploads.ini /usr/local/etc/php/conf.d/zz-php-uploads.ini

RUN a2enmod rewrite

WORKDIR /var/www/html
