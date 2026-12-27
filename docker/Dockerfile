FROM php:8.3-apache

# pcntl is only used by the test harness.
RUN docker-php-ext-install mysqli pcntl \
    && apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && sed -ri 's!/var/www/html!/app/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /app/public>\n    Require all granted\n    Options -Indexes\n</Directory>\n' \
        > /etc/apache2/conf-enabled/app.conf

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --prefer-dist
COPY . .
