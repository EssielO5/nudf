FROM php:8.4-cli

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y \
        git \
        unzip \
        libpq-dev \
        libzip-dev \
    && docker-php-ext-install \
        pdo_pgsql \
        pgsql \
        bcmath \
        exif \
        zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock* ./

RUN composer install \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

COPY docker/php-opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php-security.ini /usr/local/etc/php/conf.d/zz-security.ini

COPY . .

RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi

EXPOSE 8000

# Serveur built-in multi-workers (4) SANS reload : en mono-worker, les
# requêtes s'enfilent (~1 s chacune) et la suite e2e tombe en timeout dès
# que navigateur et SSR frappent en rafale (#39). OPcache actif
# (docker/php-opcache.ini, #44) : redémarrer le conteneur après une modif
# PHP (`docker compose restart api`), le bytecode ne se révalide pas seul.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]