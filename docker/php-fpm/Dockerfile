FROM docker.io/library/php:8.3-fpm

# Install system dependencies
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libicu-dev \
    zip \
    unzip \
    mariadb-client \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql mysqli
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install gd
RUN docker-php-ext-install exif pcntl bcmath zip intl

# Redis and libev-backed event loop (avoids stream_select descriptor ceiling).
RUN pecl install redis ev \
    && docker-php-ext-enable redis ev

# Install Composer
COPY --from=docker.io/library/composer:latest /usr/bin/composer /usr/bin/composer

# Konfig tuning: nilai bawaan dipakai kalau entrypoint tidak jalan
# (mis. image dipakai langsung tanpa entrypoint kustom).
COPY docker/php-fpm/zzz-tuning.conf /usr/local/etc/php-fpm.d/zzz-tuning.conf

# Entrypoint merender ulang zzz-tuning.conf dari env saat start.
COPY docker/php-fpm/entrypoint.sh /usr/local/bin/cbt-entrypoint.sh
RUN chmod +x /usr/local/bin/cbt-entrypoint.sh
ENTRYPOINT ["/usr/local/bin/cbt-entrypoint.sh"]
CMD ["php-fpm"]

WORKDIR /var/www/html

# Seed writable/ dan public/uploads/ serta siapkan mountpoint named volumes
COPY src/writable /var/www/html/writable
COPY src/public/uploads /var/www/html/public/uploads
RUN mkdir -p \
        /opt/cbt-seed/writable \
        /opt/cbt-seed/uploads \
        /var/www/cbt-config \
        /var/www/html/vendor \
        /var/www/html/writable/cache \
        /var/www/html/writable/session \
        /var/www/html/writable/debugbar \
        /var/www/html/writable/uploads \
        /var/www/html/writable/logs \
        /var/www/html/writable/imports/jobs \
        /var/www/html/writable/imports/uploads \
        /var/www/html/writable/backups/exports \
        /var/www/html/writable/backups/incoming \
        /var/www/html/writable/backups/jobs \
        /var/www/html/writable/backups/rollback \
        /var/www/html/writable/backups/work \
        /var/www/html/public/uploads/kiosk \
        /var/www/html/public/uploads/questions \
        /var/www/html/public/static \
        /var/www/html/public/ui-bundle \
    && cp -a /var/www/html/writable/. /opt/cbt-seed/writable/ \
    && cp -a /var/www/html/public/uploads/. /opt/cbt-seed/uploads/ \
    && chown -R www-data:www-data /var/www/html /opt/cbt-seed \
    && chown root:www-data /var/www/cbt-config \
    && chmod 750 /var/www/cbt-config \
    && find /var/www/html/writable /var/www/html/public/uploads /var/www/html/public/static /var/www/html/public/ui-bundle /opt/cbt-seed -type d -exec chmod 775 {} + \
    && find /var/www/html/writable /var/www/html/public/uploads /opt/cbt-seed -type f -exec chmod 664 {} + \
    && chmod 700 /var/www/html/writable/imports /var/www/html/writable/imports/jobs /var/www/html/writable/imports/uploads /var/www/html/writable/backups /var/www/html/writable/backups/exports /var/www/html/writable/backups/incoming /var/www/html/writable/backups/jobs /var/www/html/writable/backups/rollback /var/www/html/writable/backups/work

EXPOSE 9000
