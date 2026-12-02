FROM php:8.5-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libzip-dev \
    && docker-php-ext-install -j2 pdo_mysql intl zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=dev APP_DEBUG=0
COPY . .
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts \
    && composer check-platform-reqs \
    && php bin/console importmap:install --no-interaction \
    && php bin/console assets:install public --no-interaction
RUN chmod +x /app/docker/entrypoint.sh
EXPOSE 8000
ENTRYPOINT ["/app/docker/entrypoint.sh"]
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
