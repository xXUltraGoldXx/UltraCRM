FROM node:24-slim AS web
WORKDIR /web
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

FROM php:8.5-apache
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libzip-dev unzip \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/crm.ini
COPY docker/entrypoint.sh /usr/local/bin/crm-entrypoint
COPY docker/console.sh /usr/local/bin/crm-console

WORKDIR /var/www/crm/api
COPY api/composer.json api/composer.lock api/symfony.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY api/ ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts \
    && APP_ENV=prod APP_SECRET=build JWT_PASSPHRASE=build php bin/console assets:install public \
    && rm -rf var && mkdir var && chown www-data:www-data var
COPY --from=web /web/dist/ public/

ENV APP_ENV=prod \
    JWT_SECRET_KEY=/var/lib/crm/jwt/private.pem \
    JWT_PUBLIC_KEY=/var/lib/crm/jwt/public.pem
VOLUME /var/lib/crm
ENTRYPOINT ["crm-entrypoint"]
CMD ["apache2-foreground"]
