#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 1. PHP版本检查 ==="
docker compose exec -T php php -v | head -1

echo ""
echo "=== 2. 检查 MerchantApplyController 语法 ==="
docker compose exec -T php php -l /var/www/html/app/Http/Controllers/Api/Escrow/MerchantApplyController.php

echo ""
echo "=== 3. 检查 TronService 语法 ==="
docker compose exec -T php php -l /var/www/html/app/Services/TronService.php

echo ""
echo "=== 4. 检查路由是否存在 ==="
docker compose exec -T php php artisan route:list 2>/dev/null | grep -i "merchant.*apply" || echo "route not found in list"

echo ""
echo "=== 5. 清最新日志后模拟请求 ==="
docker compose exec -T php bash -c "echo '' > /var/www/html/storage/logs/laravel.log"
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$kernel = \$app->make('Illuminate\Contracts\Http\Kernel');

try {
    \$tronService = app('App\Services\TronService');
    echo 'TronService loaded OK' . PHP_EOL;
} catch (\Throwable \$e) {
    echo 'TronService ERROR: ' . \$e->getMessage() . PHP_EOL;
    echo 'File: ' . \$e->getFile() . ':' . \$e->getLine() . PHP_EOL;
}

try {
    \$ctrl = app('App\Http\Controllers\Api\Escrow\MerchantApplyController');
    echo 'Controller loaded OK' . PHP_EOL;
} catch (\Throwable \$e) {
    echo 'Controller ERROR: ' . \$e->getMessage() . PHP_EOL;
    echo 'File: ' . \$e->getFile() . ':' . \$e->getLine() . PHP_EOL;
}
"

echo ""
echo "=== 6. 查看最新日志 ==="
docker compose exec -T php tail -30 /var/www/html/storage/logs/laravel.log
