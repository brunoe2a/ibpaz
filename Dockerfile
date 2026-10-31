# ============================================================
# Sistema IBPaz — imagem de producao (EasyPanel)
#
# Stage 1 monta os assets. O Wayfinder gera tipos TypeScript a partir das rotas
# do Laravel durante o `npm run build`, entao o stage de frontend precisa de PHP
# e do vendor/ instalado — nao da para separar em "so Node".
#
# PHP 8.4 nos dois stages: o composer.lock resolve symfony 8.1 (>=8.4.1) e
# spatie/laravel-activitylog 5.x (^8.4). O composer.json fixa config.platform.php
# em 8.4.1 para o lock nao depender do PHP da maquina de quem roda composer update.
# O `check-platform-reqs` apos cada install confere o PHP real da imagem — sem ele o
# pin de plataforma esconderia uma imagem errada ate o runtime.
# ============================================================
FROM php:8.4-cli-alpine AS frontend

# O npm da imagem le um package-lock.json gerado no Windows, e versoes diferentes de npm
# discordam sobre as peer/bundled deps dos pacotes wasm (@emnapi/*) — o mais novo aceita o
# lock do mais antigo, o contrario nao. Por isso a versao e fixada aqui em vez de aceitar o
# que o Alpine servir no dia. Mesma ideia do config.platform do PHP.
RUN apk add --no-cache nodejs npm \
    && npm install -g npm@11.6.2

# Extensoes exigidas pelo Laravel enquanto o Wayfinder roda o artisan no build.
RUN apk add --no-cache \
    sqlite-dev \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    libxml2-dev \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install \
        pdo_sqlite \
        pdo_mysql \
        mbstring \
        zip \
        intl \
        gd \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --prefer-dist

RUN composer check-platform-reqs --no-dev

COPY . .

RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi 2>/dev/null || true

RUN npm ci

RUN npm run build

# ============================================================
# Stage 2: aplicacao (nginx + php-fpm + worker da fila)
# ============================================================
FROM php:8.4-fpm-alpine AS app

RUN apk add --no-cache \
    nginx \
    supervisor \
    curl \
    zip \
    unzip \
    mysql-client \
    mariadb-connector-c \
    libpng \
    libjpeg-turbo \
    freetype \
    libzip \
    icu-libs \
    oniguruma \
    libxml2 \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    libzip-dev \
    icu-dev \
    oniguruma-dev \
    libxml2-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mbstring \
        exif \
        pcntl \
        bcmath \
        gd \
        zip \
        intl \
        opcache \
    && apk del \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        libzip-dev \
        icu-dev \
        oniguruma-dev \
        libxml2-dev \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

RUN composer check-platform-reqs --no-dev

COPY . .

COPY --from=frontend /app/public/build public/build

RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi

RUN mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 775 storage bootstrap/cache

RUN rm -f /etc/nginx/http.d/default.conf
COPY docker/nginx.conf /etc/nginx/http.d/default.conf

COPY docker/php.ini /usr/local/etc/php/conf.d/99-custom.ini

COPY docker/supervisord.conf /etc/supervisord.conf

COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

HEALTHCHECK --interval=30s --timeout=3s --start-period=15s --retries=3 \
    CMD curl -f http://localhost/up || exit 1

EXPOSE 80

ENTRYPOINT ["/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
