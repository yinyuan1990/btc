<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;

$forexAddress = 'TERie52w4J8xQcDda3Y75D7eAttxZxaHj8';

echo "=== 外汇平台地址: {$forexAddress} ===\n\n";

// 查最近完成的订单
echo "=== 最近完成的外汇订单 ===\n";
$orders = EscrowOrder::where('source', 'forex')
    ->orderByDesc('id')
    ->limit(10)
    ->get();
foreach ($orders as $o) {
    $statusMap = [0 => '待匹配', 1 => '待付款', 2 => '已锁定', 3 => '已付款', 4 => '已完成', 5 => '已取消'];
    $s = $statusMap[$o->status] ?? $o->status;
    echo "ID={$o->id} | {$o->order_no} | {$o->usdt_amount} USDT | {$s} | chain_tx={$o->chain_tx_hash} | forex_wallet={$o->forex_wallet}\n";
}

// 查链上余额
echo "\n=== 链上余额查询 ===\n";
try {
    $blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
    
    // USDT余额
    $usdtBalance = $blockchain->getUsdtBalance($forexAddress);
    echo "USDT余额: {$usdtBalance}\n";
    
    // TRX余额
    $trxBalance = $blockchain->getTrxBalance($forexAddress);
    echo "TRX余额: {$trxBalance}\n";
} catch (\Exception $e) {
    echo "查询失败: {$e->getMessage()}\n";
}
