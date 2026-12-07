# Image PHP 8.5-fpm de développement (Composer, console, PHPUnit, php-fpm).
# Aucun Node.js : les assets sont gérés par AssetMapper.
FROM php:8.5-fpm

# UID/GID de l'utilisateur WSL (1000 par défaut) pour que les fichiers créés
# dans le conteneur appartiennent à l'utilisateur de l'hôte.
ARG UID=1000
ARG GID=1000

# Opcache est intégré à PHP 8.5 (rien à installer, réglé dans php.ini).
RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip \
        libicu-dev libzip-dev \
        libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip gd \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# PCOV : couverture de code, désactivé par défaut (pcov.enabled=0 dans php.ini)
RUN pecl install pcov && docker-php-ext-enable pcov

# Composer (binaire officiel)
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Configuration PHP de dev
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-dev.ini

# Utilisateur applicatif aligné sur l'hôte
RUN groupadd --gid "${GID}" app 2>/dev/null || true \
    && useradd --uid "${UID}" --gid "${GID}" --create-home --shell /bin/bash app 2>/dev/null || true \
    && mkdir -p /var/www/html && chown "${UID}:${GID}" /var/www/html

ENV COMPOSER_HOME=/home/app/.composer
WORKDIR /var/www/html
USER ${UID}:${GID}

EXPOSE 9000
CMD ["php-fpm"]
