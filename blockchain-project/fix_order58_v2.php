<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\EscrowOrderService;

echo "=== 修复订单 #58 (v2) ===\n\n";

$order = EscrowOrder::find(58);
echo "当前状态: {$order->status}\n";
echo "forex_wallet: {$order->forex_wallet}\n";
echo "usdt_amount: {$order->usdt_amount}\n\n";

echo "步骤1: 回退订单状态到 STATUS_PAID(2)...\n";
$order->status = EscrowOrder::STATUS_PAID;
$order->completed_at = null;
$order->save();
echo "OK\n\n";

echo "步骤2: 调用 releaseOrder（现在会验证 lock TX，REVERT 时自动降级直接转账）...\n";
try {
    $service = app(EscrowOrderService::class);
    $result = $service->releaseOrder(58);
    echo "释放结果: " . ($result ? "成功" : "失败") . "\n\n";
    
    $order->refresh();
    echo "最终状态: {$order->status}\n";
    echo "chain_tx_hash: {$order->chain_tx_hash}\n";
    echo "completed_at: {$order->completed_at}\n";
} catch (\Exception $e) {
    echo "释放异常: {$e->getMessage()}\n";
    echo "\n回退到已完成状态...\n";
    $order->status = EscrowOrder::STATUS_COMPLETED;
    $order->completed_at = now();
    $order->save();
}

echo "\n步骤3: 等待3秒后检查链上余额...\n";
sleep(3);
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
try {
    $usdt = $blockchain->getUsdtBalance($order->forex_wallet);
    echo "forex_wallet ({$order->forex_wallet}): USDT={$usdt}\n";
} catch (\Exception $e) {
    echo "查询余额失败: {$e->getMessage()}\n";
}

echo "\n=== hy.txt releaseOrder 日志 ===\n";
$logFile = '/var/www/html/hy.txt';
if (file_exists($logFile)) {
    $lines = file($logFile);
    foreach ($lines as $line) {
        if (stripos($line, 'releaseOrder') !== false || 
            stripos($line, 'verifyTx') !== false ||
            stripos($line, '直接转账') !== false) {
            echo $line . "\n";
        }
    }
}
