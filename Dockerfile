FROM node:22-alpine AS assets

WORKDIR /app

COPY . .

RUN npm install --no-audit --no-fund \
    && npm run build

FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev \
    && docker-php-ext-install mbstring pdo_mysql \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod headers rewrite

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . /var/www/html
COPY --from=assets /app/public/build /var/www/html/public/build

WORKDIR /var/www/html

RUN printf '%s\n' \
        'ServerSignature Off' \
        'ServerTokens Prod' \
        '' \
        '<Directory "/var/www/html">' \
        '    AllowOverride All' \
        '    Options +FollowSymLinks -Indexes' \
        '    Require all granted' \
        '</Directory>' \
        '' \
        '<DirectoryMatch "^/var/www/html/(vendor|storage|bootstrap|config|database|resources|routes|tests|docker)(/|$)">' \
        '    Require all denied' \
        '</DirectoryMatch>' \
        '' \
        '<Directory "/var/data">' \
        '    Require all denied' \
        '</Directory>' \
        '' \
        '<Directory "/var/data/uploads">' \
        '    AllowOverride None' \
        '    Options -Indexes -ExecCGI' \
        '    Require all granted' \
        '    RemoveHandler .php .phtml .php3 .php4 .php5 .php7 .phps .cgi .pl .asp .aspx .sh .bash' \
        '    RemoveType .php .phtml .php3 .php4 .php5 .php7 .phps .cgi .pl .asp .aspx .sh .bash' \
        '' \
        '    <FilesMatch "(?i)\.(php|phtml|php3|php4|php5|php7|phps|cgi|pl|asp|aspx|sh|bash)$">' \
        '        SetHandler None' \
        '        Require all denied' \
        '    </FilesMatch>' \
        '</Directory>' \
        '' \
        '<Directory "/var/data/private_uploads">' \
        '    Require all denied' \
        '</Directory>' \
        '' \
        '<LocationMatch "^/uploads/(registration|death_certificates|receipts)(/|$)">' \
        '    Require all denied' \
        '</LocationMatch>' \
        '' \
        '<FilesMatch "^(artisan|composer\.(json|lock)|package\.json|phpunit\.xml|vite\.config\.js)$">' \
        '    Require all denied' \
        '</FilesMatch>' \
        > /etc/apache2/conf-available/app.conf \
    && a2enconf app \
    && mkdir -p \
        /var/www/html/storage/framework/cache/data \
        /var/www/html/storage/framework/sessions \
        /var/www/html/storage/framework/views \
        /var/www/html/storage/logs \
        /var/www/html/bootstrap/cache \
        /var/data/uploads \
        /var/data/private_uploads \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && chown -R www-data:www-data \
        /var/www/html/storage \
        /var/www/html/bootstrap/cache \
        /var/data \
    && chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache \
    && chmod -R 775 /var/data

EXPOSE 80

CMD set -eu; \
    mkdir -p /var/data/uploads /var/data/private_uploads; \
    if [ -d /var/www/html/uploads ] && [ ! -L /var/www/html/uploads ]; then rmdir /var/www/html/uploads; fi; \
    if [ -d /var/www/html/storage/private_uploads ] && [ ! -L /var/www/html/storage/private_uploads ]; then rmdir /var/www/html/storage/private_uploads; fi; \
    ln -sfn /var/data/uploads /var/www/html/uploads; \
    ln -sfn /var/data/private_uploads /var/www/html/storage/private_uploads; \
    chown www-data:www-data /var/data /var/data/uploads /var/data/private_uploads; \
    exec apache2-foreground
