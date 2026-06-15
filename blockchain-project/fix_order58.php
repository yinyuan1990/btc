<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\EscrowOrderService;

echo "=== 修复订单 #58 ===\n\n";

$order = EscrowOrder::find(58);
echo "当前状态: {$order->status} (3=已完成)\n";
echo "forex_wallet: {$order->forex_wallet}\n";
echo "source: {$order->source}\n";
echo "usdt_amount: {$order->usdt_amount}\n\n";

if ($order->status != 3) {
    echo "订单不是已完成状态，无需修复\n";
    exit;
}

echo "步骤1: 回退订单状态到 STATUS_PAID(2)...\n";
$order->status = EscrowOrder::STATUS_PAID;
$order->completed_at = null;
$order->save();
echo "OK - 状态已回退到 {$order->status}\n\n";

echo "步骤2: 调用 releaseOrder 执行真正的链上释放...\n";
try {
    $service = app(EscrowOrderService::class);
    $result = $service->releaseOrder(58);
    echo "释放结果: " . ($result ? "成功" : "失败") . "\n\n";
    
    $order->refresh();
    echo "最终状态: {$order->status}\n";
    echo "chain_tx_hash: {$order->chain_tx_hash}\n";
    echo "completed_at: {$order->completed_at}\n";
} catch (\Exception $e) {
    echo "释放失败: {$e->getMessage()}\n";
    echo "回退订单状态到已完成...\n";
    $order->status = EscrowOrder::STATUS_COMPLETED;
    $order->completed_at = now();
    $order->save();
}

echo "\n=== 检查链上余额 ===\n";
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
try {
    $usdt = $blockchain->getUsdtBalance($order->forex_wallet);
    echo "forex_wallet ({$order->forex_wallet}): USDT={$usdt}\n";
} catch (\Exception $e) {
    echo "查询余额失败: {$e->getMessage()}\n";
}
