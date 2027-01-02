FROM php:8.2-apache

# Instal dependensi sistem yang dibutuhkan untuk ekstensi MongoDB dan Composer
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    pkg-config \
    libssl-dev \
    && pecl install mongodb \
    && docker-php-ext-enable mongodb \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Salin Composer binary resmi
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Instal dependency Composer terlebih dahulu agar layer cache optimal
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Salin seluruh kode aplikasi
COPY . .

# Pastikan folder upload avatar tersedia dan dapat ditulis oleh Apache
RUN mkdir -p /var/www/html/assets/uploads/avatars \
    && chown -R www-data:www-data /var/www/html/assets/uploads

# Konfigurasikan Apache agar menggunakan variabel PORT dari Render (default 10000)
CMD ["sh", "-c", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf && sed -i \"s/:80/:${PORT}/\" /etc/apache2/sites-available/000-default.conf && exec apache2-foreground"]
