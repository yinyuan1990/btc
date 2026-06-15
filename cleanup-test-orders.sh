#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Cleanup Test Orders ==="

docker compose exec -T php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// Cancel test orders created in this session (id 49, 50, 51)
$testIds = [49, 50, 51];
foreach ($testIds as $id) {
    $order = DB::table("escrow_orders")->where("id", $id)->first();
    if ($order && $order->status != 4 && $order->status != 3) {
        DB::table("escrow_orders")->where("id", $id)->update([
            "status" => 4,
            "cancelled_at" => now(),
        ]);
        
        // Restore listing available_amount
        $listing = DB::table("merchant_listings")->where("merchant_id", $order->merchant_id)->where("status", 1)->first();
        if ($listing) {
            DB::table("merchant_listings")->where("id", $listing->id)->increment("available_amount", $order->usdt_amount);
            echo "Order #{$id}: cancelled, restored {$order->usdt_amount} to listing #{$listing->id}\n";
        } else {
            echo "Order #{$id}: cancelled (no listing to restore)\n";
        }
    } else {
        echo "Order #{$id}: " . ($order ? "already status={$order->status}" : "not found") . "\n";
    }
}

// Show current listing state
$listing = DB::table("merchant_listings")->where("id", 19)->first();
echo "\nListing #19 available_amount: {$listing->available_amount}\n";
'

echo "=== Done ==="
