#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 清日志 ==="
docker compose exec -T php bash -c "echo '' > /var/www/html/storage/logs/laravel.log"

echo "=== 用 tinker 模拟apply请求 ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 先找到有用户
\$user = \App\Models\User::first();
if (!\$user) {
    echo 'No users found!' . PHP_EOL;
    exit(1);
}
echo 'User: ' . \$user->user_id . ' - ' . \$user->phone . PHP_EOL;

// 测试 TronService 能否正常工作
try {
    \$tronService = app(\App\Services\TronService::class);
    echo 'TronService instantiated OK' . PHP_EOL;
    
    // 测试 verifyUSDTTransaction
    echo 'Testing verifyUSDTTransaction...' . PHP_EOL;
    \$result = \$tronService->verifyUSDTTransaction(
        'db1c30cb6c43cc23b764fe6dfbbac191458b87b557ab9e20832558a1b2d9bf6f',
        env('TRON_PLATFORM_ADDRESS'),
        1000.0
    );
    echo 'Result: ' . json_encode(\$result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
} catch (\Throwable \$e) {
    echo 'ERROR: ' . \$e->getMessage() . PHP_EOL;
    echo 'File: ' . \$e->getFile() . ':' . \$e->getLine() . PHP_EOL;
    echo 'Trace: ' . PHP_EOL . \$e->getTraceAsString() . PHP_EOL;
}
"

echo ""
echo "=== 查看日志 ==="
docker compose exec -T php cat /var/www/html/storage/logs/laravel.log | grep -v 'max-time' | tail -30
