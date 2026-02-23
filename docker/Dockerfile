FROM php:8.2-fpm AS builder

# ── Instalar dependencias del sistema ──
RUN apt-get update && apt-get install -y --no-install-recommends \
    zip \
    unzip \
    git \
    curl \
    default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

# ── Instalar extensiones PHP necesarias ──
RUN docker-php-install intl pdo pdo_mysql redis mbstring tokenizer

# ── Instalar extensión Redis ──
RUN pecl install redis && docker-php-enable redis

# ── Instalar Composer ──
COPY --from=composer:latest /usr/local/bin/composer /usr/local/bin/composer

# ── Copiar archivos del proyecto ──
WORKDIR /var/www
COPY . .

# ── Instalar dependencias PHP ──
RUN composer install --no-dev --optimize-autoloader --no-interaction

# ──────────────────────────────────────────────────────────
# Imagen final con Nginx
# ──────────────────────────────────────────────────────────
FROM php:8.2-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
    nginx \
    default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

RUN docker-php-install intl pdo pdo_mysql mbstring tokenizer
RUN pecl install redis && docker-php-enable redis

# ── Configuración de Nginx ──
COPY docker/nginx.conf /etc/nginx/sites-enabled/default

# ── Copiar app compilada ──
WORKDIR /var/www
COPY --from=builder /var/www /var/www
RUN chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache

# ── PHP-FPM config ──
COPY docker/php-fpm.conf /etc/php/8.2/fpm/pool.d/www.conf 2>/dev/null || true

EXPOSE 80

# ── Entrypoint: inicia PHP-FPM + Nginx ──
CMD ["sh", "-c", "php-fpm -D && nginx -g 'daemon off;'"]
