#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 清缓存 ==="
docker compose exec -T php php artisan config:clear 2>/dev/null
docker compose exec -T php php artisan cache:clear 2>/dev/null

echo ""
echo "=== 语法检查 ==="
docker compose exec -T php php -l /var/www/html/app/Services/TronService.php

echo ""
echo "=== 测试 verifyUSDTTransaction ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

try {
    \$tronService = app(\App\Services\TronService::class);
    echo 'TronService OK' . PHP_EOL;
    
    \$result = \$tronService->verifyUSDTTransaction(
        'db1c30cb6c43cc23b764fe6dfbbac191458b87b557ab9e20832558a1b2d9bf6f',
        env('TRON_PLATFORM_ADDRESS'),
        1000.0
    );
    echo json_encode(\$result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
} catch (\Throwable \$e) {
    echo 'ERROR: ' . \$e->getMessage() . PHP_EOL;
    echo 'File: ' . \$e->getFile() . ':' . \$e->getLine() . PHP_EOL;
}
"
