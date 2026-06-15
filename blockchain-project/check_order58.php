<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;

echo "=== 订单 #58 完整信息 ===\n";
$o = EscrowOrder::find(58);
echo "order_no: {$o->order_no}\n";
echo "status: {$o->status}\n";
echo "usdt_amount: {$o->usdt_amount}\n";
echo "chain_tx_hash: {$o->chain_tx_hash}\n";
echo "forex_wallet: {$o->forex_wallet}\n";
echo "pool_type: {$o->pool_type}\n";
echo "paid_at: {$o->paid_at}\n";
echo "completed_at: {$o->completed_at}\n\n";

// 查看hy.txt日志中关于order 58的记录
echo "=== hy.txt 中订单58相关日志 ===\n";
$logFile = '/var/www/html/hy.txt';
if (file_exists($logFile)) {
    $lines = file($logFile);
    foreach ($lines as $line) {
        if (strpos($line, '58') !== false || strpos($line, 'release') !== false || strpos($line, 'Release') !== false) {
            echo $line;
        }
    }
} else {
    echo "hy.txt 不存在\n";
}

// 查 Laravel 日志
echo "\n=== Laravel 日志中 release 相关 ===\n";
$laravelLog = '/var/www/html/storage/logs/laravel.log';
if (file_exists($laravelLog)) {
    $content = file_get_contents($laravelLog);
    $lines = explode("\n", $content);
    $total = count($lines);
    $start = max(0, $total - 100);
    for ($i = $start; $i < $total; $i++) {
        if (strpos($lines[$i], 'release') !== false || strpos($lines[$i], 'Release') !== false || strpos($lines[$i], '#58') !== false || strpos($lines[$i], 'releaseUSDT') !== false || strpos($lines[$i], 'releaseToForex') !== false) {
            echo $lines[$i] . "\n";
        }
    }
} else {
    echo "laravel.log 不存在\n";
}

// 检查链上交易
echo "\n=== 检查链上 chain_tx_hash ===\n";
if ($o->chain_tx_hash) {
    echo "Lock TX: https://nile.tronscan.org/#/transaction/{$o->chain_tx_hash}\n";
}

// 检查所有相关地址余额
echo "\n=== 链上余额 ===\n";
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
$addresses = [
    'forex_wallet (TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe)' => 'TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe',
    'wallet_address (TERie52w4J8xQcDda3Y75D7eAttxZxaHj8)' => 'TERie52w4J8xQcDda3Y75D7eAttxZxaHj8',
    'platform_address (config)' => config('blockchain.tron.platform_address', ''),
    'escrow_contract' => config('blockchain.tron.escrow_contract', ''),
];
foreach ($addresses as $label => $addr) {
    if (empty($addr)) { echo "{$label}: (empty)\n"; continue; }
    try {
        $usdt = $blockchain->getUsdtBalance($addr);
        echo "{$label}: USDT={$usdt}\n";
    } catch (\Exception $e) {
        echo "{$label}: error - {$e->getMessage()}\n";
    }
}
