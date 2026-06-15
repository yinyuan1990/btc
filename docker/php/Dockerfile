FROM php:7.4-fpm

# 系统依赖
RUN apt-get update && apt-get install -y \
    git curl zip unzip libpng-dev libjpeg-dev libfreetype6-dev \
    libonig-dev libxml2-dev libzip-dev libssl-dev libgmp-dev pkg-config \
    supervisor cron \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip sockets gmp \
    && pecl install redis-5.3.7 mongodb-1.16.2 \
    && docker-php-ext-enable redis mongodb \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:2.2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# 先复制 composer 文件并安装依赖（利用 Docker 缓存层）
COPY blockchain-project/composer.json blockchain-project/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs 2>/dev/null || true

# 复制完整代码
COPY blockchain-project/ .

# 完成 composer autoload
RUN composer install --no-dev --optimize-autoloader --ignore-platform-reqs 2>/dev/null || true

# 目录权限
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 775 storage bootstrap/cache

# PHP 配置
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini

# Supervisor 配置（队列 worker）
COPY docker/php/supervisord.conf /etc/supervisor/conf.d/app.conf

# 启动脚本
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000

CMD ["/usr/local/bin/entrypoint.sh"]
