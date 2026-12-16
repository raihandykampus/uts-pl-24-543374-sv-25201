FROM dunglas/frankenphp:1.14.1-php8.3.37-bookworm

# Install system dependencies and required PHP extensions for PostgreSQL and Laravel
RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    pcntl \
    bcmath \
    zip \
    opcache

# Apply targeted pinned security patches for Debian Bookworm OS packages
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        linux-libc-dev=6.1.194-1 \
        bsdutils=1:2.38.1-5+deb12u4 \
        libblkid1=2.38.1-5+deb12u4 \
        libmount1=2.38.1-5+deb12u4 \
        libsmartcols1=2.38.1-5+deb12u4 \
        libuuid1=2.38.1-5+deb12u4 \
        mount=2.38.1-5+deb12u4 \
        util-linux=2.38.1-5+deb12u4 \
        util-linux-extra=2.38.1-5+deb12u4 \
        libc-bin=2.36-9+deb12u15 \
        libc-dev-bin=2.36-9+deb12u15 \
        libc6=2.36-9+deb12u15 \
        libc6-dev=2.36-9+deb12u15 \
        libpam-modules=1.5.2-6+deb12u3 \
        libpam-modules-bin=1.5.2-6+deb12u3 \
        libpam-runtime=1.5.2-6+deb12u3 \
        libpam0g=1.5.2-6+deb12u3 \
        libzstd1=1.5.4+dfsg2-5+deb12u1 \
    && rm -rf /var/lib/apt/lists/*

# Copy Composer binary from pinned official composer image
COPY --from=composer:2.10.3 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Configure FrankenPHP server name to listen on unprivileged HTTP port 8000
ENV SERVER_NAME=":8000" \
    HOME="/var/www"

# Copy dependency definition files first for optimal layer caching
COPY composer.json composer.lock ./

# Install dependencies without running scripts prematurely
RUN composer install --no-interaction --prefer-dist --optimize-autoloader --no-scripts

# Copy application source code
COPY . .

# Run autoload optimization now that application source code is present
RUN composer dump-autoload --optimize

# Prepare writable directories for Laravel, Prometheus SQLite, and FrankenPHP/Caddy non-root runtime
RUN mkdir -p \
        /app/storage/app/private \
        /app/storage/app/public \
        /app/storage/framework/cache/data \
        /app/storage/framework/sessions \
        /app/storage/framework/testing \
        /app/storage/framework/views \
        /app/storage/logs \
        /app/bootstrap/cache \
        /config/caddy \
        /data/caddy \
        /var/www \
    && chown -R www-data:www-data /app/storage /app/bootstrap/cache /config /data /var/www \
    && chmod -R 775 /app/storage /app/bootstrap/cache

USER www-data

EXPOSE 8000

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
