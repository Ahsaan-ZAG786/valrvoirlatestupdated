FROM node:22-bookworm-slim AS assets
WORKDIR /src
COPY package*.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build && test -s public/build/manifest.json

FROM php:8.4-apache-bookworm AS base
RUN apt-get update && apt-get install -y --no-install-recommends unzip libonig-dev libxml2-dev libsqlite3-dev \
 && docker-php-ext-install pdo_mysql bcmath mbstring dom xml xmlwriter pdo_sqlite opcache \
 && rm -rf /var/lib/apt/lists/* && a2enmod rewrite headers
WORKDIR /var/www/html
COPY . .
COPY --from=assets /src/public/build public/build
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

FROM base AS deps
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader && composer check-platform-reqs

FROM base AS verify
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: SESSION_DRIVER=array CACHE_STORE=array
RUN composer install --prefer-dist --no-interaction && find app config bootstrap routes tests database -name '*.php' -exec php -l {} \; \
 && export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" \
 && php deploy/kernel.php && php artisan route:list && php artisan migrate --force && php artisan test && php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan config:clear

FROM base AS production
COPY --from=deps /var/www/html/vendor vendor
COPY --from=deps /var/www/html/bootstrap/cache bootstrap/cache
COPY deploy/site.conf /etc/apache2/sites-available/000-default.conf
RUN echo 'Listen 8080' > /etc/apache2/ports.conf && echo 'ServerName localhost' >> /etc/apache2/apache2.conf \
 && printf 'display_errors=Off\nexpose_php=Off\nvariables_order=EGPCS\n' > /usr/local/etc/php/conf.d/production.ini \
 && mkdir -p /var/run/apache2 /var/lock/apache2 && chown -R www-data:www-data storage bootstrap/cache /var/run/apache2 /var/lock/apache2
USER www-data
EXPOSE 8080
ENTRYPOINT ["sh", "deploy/start.sh"]
CMD ["serve"]
