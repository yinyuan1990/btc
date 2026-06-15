#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Full Flow Test: createBuyOrderByConditions ==="

docker compose exec -T php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    $service = app(App\Services\Escrow\EscrowOrderService::class);
    
    $memberId = 48;
    $usdtAmount = "80.000000";
    $cnyAmount = "580.00";
    $payType = "bank";
    
    echo "Creating order: member=$memberId usdt=$usdtAmount cny=$cnyAmount pay=$payType\n\n";
    
    $order = $service->createBuyOrderByConditions($memberId, $usdtAmount, $cnyAmount, $payType);
    
    echo "=== SUCCESS ===\n";
    echo "  Order ID: {$order->id}\n";
    echo "  Order No: {$order->order_no}\n";
    echo "  Status: {$order->status} ({$order->status_text})\n";
    echo "  Merchant: {$order->merchant_id}\n";
    echo "  USDT: {$order->usdt_amount}\n";
    echo "  CNY: {$order->cny_amount}\n";
    echo "  Price: {$order->price}\n";
    echo "  PayType: {$order->pay_type}\n";
    echo "  TxHash: " . ($order->chain_tx_hash ?: "(DB-only lock)") . "\n";
    echo "  LockedAt: {$order->locked_at}\n";
    echo "  TimeoutAt: {$order->timeout_at}\n";
    
    // Verify Redis lock was released
    $lockKey = "escrow:buyer_order_lock:{$memberId}";
    $lockValue = Illuminate\Support\Facades\Redis::get($lockKey);
    echo "\n  Redis buyer lock: " . ($lockValue ? "STILL HELD (BUG!)" : "released (OK)") . "\n";
    
} catch (Exception $e) {
    echo "FAILED: " . $e->getMessage() . "\n";
    echo "File: " . basename($e->getFile()) . ":" . $e->getLine() . "\n";
}
'

echo ""
echo "=== Done ==="
