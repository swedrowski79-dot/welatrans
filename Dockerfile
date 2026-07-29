FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php-uploads.ini /usr/local/etc/php/conf.d/zz-php-uploads.ini
COPY docker/entrypoint.sh /usr/local/bin/welatrans-entrypoint.sh

RUN chmod +x /usr/local/bin/welatrans-entrypoint.sh \
    && a2enmod rewrite

WORKDIR /var/www/html
