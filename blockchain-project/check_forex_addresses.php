<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ForexPlatform;

$platform = ForexPlatform::find(1);
echo "=== 外汇平台 ID=1 ===\n";
echo "name: {$platform->name}\n";
echo "wallet_address (收款地址): {$platform->wallet_address}\n";
echo "tron_address (外汇池地址): {$platform->tron_address}\n";
echo "pool_balance: {$platform->pool_balance}\n\n";

echo "=== 链上余额 ===\n";
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();

foreach (['wallet_address' => $platform->wallet_address, 'tron_address' => $platform->tron_address] as $label => $addr) {
    if (empty($addr)) { echo "{$label}: (空)\n"; continue; }
    try {
        $usdt = $blockchain->getUsdtBalance($addr);
        $trx = $blockchain->getTrxBalance($addr);
        echo "{$label} ({$addr}):\n  USDT={$usdt}  TRX={$trx}\n";
    } catch (\Exception $e) {
        echo "{$label} ({$addr}): 查询失败 - {$e->getMessage()}\n";
    }
}

echo "\n=== forex_wallet 字段来源 ===\n";
echo "代码: \$platform->tron_address ?: \$platform->wallet_address\n";
echo "结果: " . ($platform->tron_address ?: $platform->wallet_address) . "\n";
