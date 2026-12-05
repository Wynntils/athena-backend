FROM php:8.5-apache

ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql intl gmp gd bcmath pcntl zip redis uuid opcache @composer

COPY docker/apache-site.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod rewrite headers remoteip \
 && sed -ri 's/^Listen 80$/Listen 127.0.0.1:8081/' /etc/apache2/ports.conf \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache

USER www-data
