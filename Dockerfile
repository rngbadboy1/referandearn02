FROM php:8.2-apache

# Install system dependencies (zip/unzip for composer)
RUN apt-get update && apt-get install -y \
    zip \
    unzip \
    libpng-dev \
    && docker-php-ext-install gd

# Enable Apache Rewrite Module for .htaccess
RUN a2enmod rewrite

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader

# Fix Permissions for Apache and the JSON file
RUN chown -R www-data:www-data /var/www/html \
    && chmod 755 /var/www/html \
    && chmod 666 users.json

# Copy and set permissions for entrypoint
COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Expose Port 80 (Render expects this)
EXPOSE 80

# Use custom entrypoint to run Bot + Apache
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]