#!/bin/bash
set -e
cd /www/otc/ZNHyue

echo "=== 1. 在服务器 .env 中添加 SMS_TEST_MODE ==="
# 检查是否已存在
if docker compose exec -T php grep -q 'SMS_TEST_MODE' /var/www/html/.env; then
    echo "SMS_TEST_MODE already exists, updating..."
    docker compose exec -T php sed -i 's/SMS_TEST_MODE=.*/SMS_TEST_MODE=true/' /var/www/html/.env
else
    echo "Adding SMS_TEST_MODE=true..."
    docker compose exec -T php bash -c 'echo "" >> /var/www/html/.env && echo "# 测试模式：验证码输入000000即可通过" >> /var/www/html/.env && echo "SMS_TEST_MODE=true" >> /var/www/html/.env'
fi

echo ""
echo "=== 2. 验证 .env 中的 SMS_TEST_MODE ==="
docker compose exec -T php grep 'SMS_TEST_MODE' /var/www/html/.env

echo ""
echo "=== 3. 清理缓存 ==="
docker compose exec -T php php artisan config:clear
docker compose exec -T php php artisan cache:clear
docker compose exec -T php php artisan route:clear

echo ""
echo "=== 4. 验证配置生效 ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo 'SMS_TEST_MODE=' . (env('SMS_TEST_MODE', false) ? 'true' : 'false') . PHP_EOL;
"

echo ""
echo "=== Done! 000000 验证码现在可以通过所有SMS/邮箱验证 ==="
