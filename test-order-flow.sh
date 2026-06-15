#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Test Order Flow (Phase 1) ==="

docker compose exec -T php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "--- Step 1: Test Redis Lock ---\n";
try {
    $key = "escrow:buyer_order_lock:test999";
    $token = uniqid("test_", true);
    $result = Illuminate\Support\Facades\Redis::set($key, $token, "EX", 10, "NX");
    echo "Redis::set NX result: " . var_export($result, true) . "\n";
    if ($result) {
        $script = "if redis.call(\"get\", KEYS[1]) == ARGV[1] then return redis.call(\"del\", KEYS[1]) else return 0 end";
        $delResult = Illuminate\Support\Facades\Redis::eval($script, 1, $key, $token);
        echo "Redis::eval release: " . var_export($delResult, true) . "\n";
    }
    echo "Redis lock: OK\n\n";
} catch (Exception $e) {
    echo "Redis lock ERROR: " . $e->getMessage() . "\n\n";
}

echo "--- Step 2: Create PENDING Order (manual, no Redis lock) ---\n";
try {
    DB::beginTransaction();
    
    $listing = App\Models\Escrow\MerchantListing::where("status", 1)->where("type", 2)->first();
    if (!$listing) {
        echo "No active sell listing found!\n";
        DB::rollBack();
        return;
    }
    echo "Found listing #{$listing->id}: merchant={$listing->merchant_id} price={$listing->price}\n";
    
    $usdtAmount = "68.000000";
    $cnyAmount = bcmul($usdtAmount, $listing->price, 2);
    echo "Creating order: usdt={$usdtAmount} cny={$cnyAmount}\n";
    
    $order = App\Models\Escrow\EscrowOrder::create([
        "order_no"    => App\Models\Escrow\EscrowOrder::generateOrderNo(),
        "member_id"   => 48,
        "merchant_id" => $listing->merchant_id,
        "order_type"  => 1,
        "usdt_amount" => $usdtAmount,
        "cny_amount"  => $cnyAmount,
        "price"       => $listing->price,
        "pay_type"    => "bank",
        "status"      => 0,
    ]);
    
    $listing->decrement("available_amount", $usdtAmount);
    
    DB::commit();
    
    echo "Order created: id={$order->id} status={$order->status}\n\n";
    
    echo "--- Step 3: Call lockOrder ---\n";
    $service = app(App\Services\Escrow\EscrowOrderService::class);
    
    try {
        $result = $service->lockOrder($order->id);
        echo "lockOrder result: " . var_export($result, true) . "\n";
        
        $order->refresh();
        echo "Order after lock:\n";
        echo "  Status: {$order->status} ({$order->status_text})\n";
        echo "  TxHash: " . ($order->chain_tx_hash ?: "(none)") . "\n";
        echo "  LockedAt: {$order->locked_at}\n";
        echo "  TimeoutAt: {$order->timeout_at}\n";
    } catch (Exception $e) {
        echo "lockOrder EXCEPTION: " . $e->getMessage() . "\n";
        echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
        echo "Previous: " . ($e->getPrevious() ? $e->getPrevious()->getMessage() : "none") . "\n";
        
        // Cancel the test order
        DB::table("escrow_orders")->where("id", $order->id)->update(["status" => 4]);
        $listing->increment("available_amount", $usdtAmount);
        echo "Test order cancelled.\n";
    }
    
} catch (Exception $e) {
    DB::rollBack();
    echo "Step 2 ERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
}
'

echo ""
echo "=== Done ==="
