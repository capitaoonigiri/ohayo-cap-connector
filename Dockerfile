# Local dev image for the CAP WordPress site where ohayo-cap-connector runs.
# PHP is pinned to the exact patch version used in production; WordPress and WooCommerce
# are installed by scripts/setup.sh (versions come from .env).
FROM php:8.2.36-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libicu-dev \
      mariadb-client less unzip git ca-certificates curl \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" gd mysqli pdo_mysql zip intl exif bcmath opcache \
 && a2enmod rewrite headers expires \
 && rm -rf /var/lib/apt/lists/*

# WP-CLI and Composer (the plugin keeps PHP dev tools such as phpcs/phpunit in composer.json).
RUN curl -fsSL -o /usr/local/bin/wp https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar \
 && chmod +x /usr/local/bin/wp
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
COPY docker/php-overrides.ini "$PHP_INI_DIR/conf.d/zz-overrides.ini"

WORKDIR /var/www/html
