FROM php:8.3-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libpq-dev libzip-dev libicu-dev libonig-dev libxml2-dev libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_pgsql zip intl mbstring dom gd \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/entrypoint.sh /usr/local/bin/website-entrypoint
RUN chmod +x /usr/local/bin/website-entrypoint \
    && echo 'clear_env = no' >> /usr/local/etc/php-fpm.d/www.conf \
    && printf 'upload_max_filesize=5M\npost_max_size=6M\n' > /usr/local/etc/php/conf.d/uploads.ini
WORKDIR /app
ENTRYPOINT ["website-entrypoint"]
CMD ["php-fpm"]
