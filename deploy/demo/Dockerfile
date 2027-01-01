# One container with the shop and its database, for a free demo host. A real shop uses the Dockerfile in the main folder.
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends mariadb-server git unzip libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install gd pdo_mysql opcache \
 && a2enmod rewrite headers deflate && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
COPY deploy/demo/small.cnf /etc/mysql/mariadb.conf.d/99-small.cnf
COPY deploy/demo/apache.conf /etc/apache2/sites-available/000-default.conf
RUN printf 'opcache.enable=1\nopcache.validate_timestamps=0\nopcache.memory_consumption=48\nexpose_php=0\ndisplay_errors=0\nlog_errors=1\nupload_max_filesize=8M\npost_max_size=10M\nmemory_limit=128M\nzend.exception_ignore_args=1\n' > /usr/local/etc/php/conf.d/shop.ini \
 && printf 'StartServers 2\nMinSpareServers 1\nMaxSpareServers 3\nMaxRequestWorkers 8\nMaxConnectionsPerChild 500\nServerTokens Prod\nServerSignature Off\nServerName localhost\n' > /etc/apache2/conf-available/small.conf && a2enconf small \
 && composer install --no-dev --optimize-autoloader --no-interaction && chmod +x deploy/demo/*.sh \
 && deploy/demo/build_data.sh && chown -R www-data:www-data var public/img
ENV APP_ENV=demo
CMD ["deploy/demo/start.sh"]
