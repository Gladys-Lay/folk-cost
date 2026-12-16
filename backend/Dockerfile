# Imagen del backend de Folk Cost: PHP 8.3 + extensiones de PostgreSQL + Composer
FROM php:8.3-cli-alpine

# Extensiones: pdo_pgsql/pgsql (PostgreSQL), zip (Composer), opcache (rapidez)
RUN apk add --no-cache postgresql-dev libzip-dev git unzip bash tzdata \
    && docker-php-ext-install pdo_pgsql pgsql zip opcache \
    && cp /usr/share/zoneinfo/America/La_Paz /etc/localtime && echo "America/La_Paz" > /etc/timezone \
    && printf "upload_max_filesize=10M\npost_max_size=12M\nmemory_limit=512M\ndate.timezone=America/La_Paz\n" > /usr/local/etc/php/conf.d/folkcost.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Librerías de PHP (se instalan en la imagen; luego se guardan en el volumen vendor_backend)
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

# Script de arranque (se quitan los saltos de línea de Windows por si acaso)
COPY docker/entrypoint.sh /usr/local/bin/folkcost-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/folkcost-entrypoint && chmod +x /usr/local/bin/folkcost-entrypoint

EXPOSE 8000
ENTRYPOINT ["folkcost-entrypoint"]
