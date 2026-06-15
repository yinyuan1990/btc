#!/bin/bash
set -e

cd /var/www/html

# 等待 MySQL 就绪
echo "Waiting for MySQL..."
until php -r "\$pdo = new PDO('mysql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD')); echo 'ok';" 2>/dev/null | grep -q ok; do
    sleep 2
done
echo "MySQL is ready."

# 运行数据库迁移（如果有未执行的）
php artisan migrate --force 2>/dev/null || echo "Migration skipped or failed (may be first run)"

# 清理&缓存
php artisan config:cache 2>/dev/null || true
php artisan route:cache 2>/dev/null || true

# 确保 storage 目录链接
php artisan storage:link 2>/dev/null || true

# 修复权限
chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# 设置 Laravel Scheduler crontab
echo "* * * * * cd /var/www/html && php artisan schedule:run >> /dev/null 2>&1" | crontab -
cron

# 启动 Supervisor (php-fpm + queue worker)
/usr/bin/supervisord -c /etc/supervisor/conf.d/app.conf &

# 前台运行 php-fpm
exec php-fpm
