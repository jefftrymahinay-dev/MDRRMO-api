FROM php:8.3-apache

# Install PostgreSQL development dependencies and PHP PDO driver
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Raise PHP upload limits for 5 MB photos and suppress HTML error output on JSON APIs
RUN printf "upload_max_filesize=8M\npost_max_size=10M\ndisplay_errors=Off\nlog_errors=On\n" \
    > /usr/local/etc/php/conf.d/mdrrmo.ini

# Apache document root
ENV APACHE_DOCUMENT_ROOT=/var/www/html

# Copy public API files into Apache document root
COPY public/ /var/www/html/

# Keep database helpers outside the public web root
COPY src/ /var/www/src/

# Ensure uploads directory exists and is writable by Apache
RUN mkdir -p /var/www/html/uploads/incidents \
    && chown -R www-data:www-data /var/www/html /var/www/src \
    && sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Configure Apache to listen on Render's assigned PORT (default 10000)
RUN printf '%s\n' \
    '#!/bin/sh' \
    'set -eu' \
    'PORT="${PORT:-10000}"' \
    'sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf' \
    'sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf' \
    'exec apache2-foreground' \
    > /usr/local/bin/render-entrypoint \
    && chmod +x /usr/local/bin/render-entrypoint

EXPOSE 10000

CMD ["/usr/local/bin/render-entrypoint"]
