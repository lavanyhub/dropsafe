FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libjpeg62-turbo-dev libpng-dev libwebp-dev libavif-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif && docker-php-ext-install gd pdo_mysql opcache pcntl \
 && pecl install redis && docker-php-ext-enable redis \
 && a2enmod rewrite headers deflate && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN sed -ri 's!/var/www/html!/app/public!g' /etc/apache2/sites-available/*.conf \
 && sed -ri 's!/var/www/!/app/public!g' /etc/apache2/apache2.conf \
 && printf 'opcache.enable=1\nopcache.validate_timestamps=0\nexpose_php=0\ndisplay_errors=0\nupload_max_filesize=8M\npost_max_size=10M\nzend.exception_ignore_args=1\n' > /usr/local/etc/php/conf.d/shop.ini
WORKDIR /app
COPY . .
RUN composer install --no-dev --optimize-autoloader && chown -R www-data:www-data var public/img
