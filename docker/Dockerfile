FROM php:8.3-apache

# Extensions PHP nécessaires + modules Apache
RUN docker-php-ext-install pdo_mysql opcache \
    && a2enmod rewrite headers

COPY php.ini /usr/local/etc/php/conf.d/zz-gaminghub.ini
COPY vhost.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
