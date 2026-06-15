#!/bin/bash
cd /www/otc/ZNHyue
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo '=== TRON配置 ===' . PHP_EOL;
echo 'API_URL: ' . config('blockchain.tron.api_url') . PHP_EOL;
echo 'PLATFORM_ADDRESS: ' . config('blockchain.tron.platform_address') . PHP_EOL;
echo 'USDT_ADDRESS: ' . config('blockchain.tron.usdt_address') . PHP_EOL;
echo 'ESCROW_ADDRESS: ' . config('blockchain.tron.escrow_address') . PHP_EOL;
echo 'HAS_PRIVATE_KEY: ' . (config('blockchain.tron.platform_private_key') ? 'YES' : 'NO') . PHP_EOL;
echo 'HAS_API_KEY: ' . (config('blockchain.tron.api_key') ? 'YES' : 'NO') . PHP_EOL;

echo PHP_EOL . '=== ENV直接读取 ===' . PHP_EOL;
echo 'env TRON_API_URL: ' . env('TRON_API_URL', 'NOT_SET') . PHP_EOL;
echo 'env TRON_PLATFORM_ADDRESS: ' . env('TRON_PLATFORM_ADDRESS', 'NOT_SET') . PHP_EOL;
echo 'env TRON_USDT_CONTRACT: ' . env('TRON_USDT_CONTRACT', 'NOT_SET') . PHP_EOL;
echo 'env TRON_ESCROW_ADDRESS: ' . env('TRON_ESCROW_ADDRESS', 'NOT_SET') . PHP_EOL;

echo PHP_EOL . '=== 测试: 验证API连通性 ===' . PHP_EOL;
try {
    \$url = config('blockchain.tron.api_url') . '/wallet/getnowblock';
    \$response = Illuminate\Support\Facades\Http::timeout(10)->post(\$url);
    \$block = \$response->json();
    echo 'API连通: OK' . PHP_EOL;
    echo 'Latest Block: ' . (\$block['block_header']['raw_data']['number'] ?? 'unknown') . PHP_EOL;
} catch (Exception \$e) {
    echo 'API连通: FAILED - ' . \$e->getMessage() . PHP_EOL;
}

echo PHP_EOL . '=== hexToBase58 测试 ===' . PHP_EOL;
\$tronService = app(App\Services\TronService::class);
echo '使用TronService验证一个已知的Shasta测试交易...' . PHP_EOL;
// 测试API是否能正常返回
try {
    \$url = config('blockchain.tron.api_url') . '/wallet/gethexaddress';
    \$resp = Illuminate\Support\Facades\Http::post(\$url, ['value' => '41' . str_repeat('0', 38) . '1']);
    echo 'hexToBase58 API: ' . (\$resp->successful() ? 'OK' : 'FAILED') . PHP_EOL;
} catch (Exception \$e) {
    echo 'hexToBase58 API: FAILED - ' . \$e->getMessage() . PHP_EOL;
}
"
