FROM php:8.3-apache

RUN docker-php-ext-install mysqli

# Serve the public/ directory.
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf

WORKDIR /var/www/html
COPY composer.json composer.lock ./
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist

COPY src ./src
COPY public ./public
RUN composer dump-autoload --no-dev --optimize
