# ---------- site
FROM node:24-alpine AS site
WORKDIR /site
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend ./
RUN npm run build

# ---------- base com a mesma versão de PHP da hospedagem
FROM php:8.4-apache AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    && sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

# ---------- testes da API
FROM base AS testes
RUN docker-php-ext-install pcntl
WORKDIR /projeto/api
COPY api/composer.json api/composer.lock ./
RUN composer install --no-scripts --no-autoloader --no-interaction --no-progress
COPY api ./
COPY frontend/public/fotos /projeto/frontend/public/fotos
RUN composer dump-autoload
CMD ["vendor/bin/phpunit"]

# ---------- pacotes da API, sem os de desenvolvimento
FROM base AS api
WORKDIR /api
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress
COPY api ./
RUN rm -rf tests public phpunit.xml phpstan.neon \
    # Datas em centenas de idiomas que a loja não usa, para o pacote de publicação ficar menor.
    && find vendor/nesbot/carbon/src/Carbon/Lang -name '*.php' ! -name 'en.php' ! -name 'pt*.php' -delete \
    && composer dump-autoload --no-dev

# ---------- loja: site, API e Apache, na estrutura de pastas da hospedagem
FROM base AS loja
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" && docker-php-ext-enable opcache
COPY --from=site /site/dist ./
COPY api/public ./
COPY --from=api /api ./sistema
RUN chown -R www-data sistema/storage sistema/bootstrap/cache
