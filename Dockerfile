FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev git unzip \
 && docker-php-ext-install pdo_mysql opcache pcntl && pecl install redis && docker-php-ext-enable redis \
 && a2enmod rewrite headers expires && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APACHE_DOCUMENT_ROOT=/app/public
RUN sed -ri 's!/var/www/html!/app/public!g' /etc/apache2/sites-available/*.conf \
 && sed -ri 's!/var/www/!/app/public!g' /etc/apache2/apache2.conf \
 && printf 'opcache.enable=1\nopcache.validate_timestamps=0\n' > /usr/local/etc/php/conf.d/opcache-prod.ini
WORKDIR /app
COPY . .
RUN composer install --no-dev --optimize-autoloader && chown -R www-data:www-data var
