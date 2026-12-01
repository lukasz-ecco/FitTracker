# --- ETAP WSPÓLNY (baza dla dev i prod) ---
FROM dunglas/frankenphp:1-php8.4-alpine AS base

# FrankenPHP domyślnie używa katalogu /app i serwuje /app/public/index.php
WORKDIR /app

# Bardzo ważne: bez SERVER_NAME=:80 FrankenPHP próbuje wystawiać HTTPS (port 443)
# z własnym certyfikatem. :80 mówi mu: słuchaj czystego HTTP na porcie 80.
ENV SERVER_NAME=:80

# Narzędzia systemowe w Alpine (apk zamiast apt-get) potrzebne dla Composera
RUN apk update && apk upgrade --no-cache && apk add --no-cache \
    git \
    unzip

# Wbudowany w FrankenPHP skrypt instalujący rozszerzenia PHP oraz samego Composera!
RUN install-php-extensions \
    pdo_pgsql \
    intl \
    opcache \
    zip \
    @composer

# --- ETAP DEVELOPERSKI (pod Twój lokalny docker-compose z volumes) ---
FROM base AS dev

# --- ETAP PRODUKCYJNY (pod CI/CD i rejestr ghcr.io) ---
FROM base AS prod

ENV APP_ENV=prod

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-progress --no-interaction --prefer-dist

COPY . .

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php bin/console importmap:install \
    && php bin/console tailwind:build --minify \
    && php bin/console asset-map:compile