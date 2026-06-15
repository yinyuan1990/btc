<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\MerchantListing;

$orderIds = [53, 54, 55, 56, 57];

foreach ($orderIds as $id) {
    $order = EscrowOrder::find($id);
    if (!$order) {
        echo "Order #{$id}: not found\n";
        continue;
    }
    if (in_array($order->status, [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])) {
        echo "Order #{$id}: already " . ($order->status == EscrowOrder::STATUS_COMPLETED ? 'completed' : 'cancelled') . "\n";
        continue;
    }

    DB::transaction(function () use ($order) {
        // 恢复挂单可用量
        $listing = MerchantListing::where('merchant_id', $order->merchant_id)
            ->where('payment_method', $order->pay_type)
            ->where('status', 1)
            ->first();
        if ($listing) {
            $listing->available_amount = bcadd($listing->available_amount, $order->usdt_amount, 6);
            $listing->save();
            echo "  Listing #{$listing->id}: restored {$order->usdt_amount} USDT (now {$listing->available_amount})\n";
        }

        $order->status = EscrowOrder::STATUS_CANCELLED;
        $order->cancelled_at = now();
        $order->admin_note = '清理测试订单，释放保证金';
        $order->save();
    });

    echo "Order #{$id} ({$order->order_no}): CANCELLED - {$order->usdt_amount} USDT released\n";
}

echo "\n=== 取消后状态 ===\n";
$merchant = DB::table('otc_merchants')->where('id', 8)->first();
$locked = EscrowOrder::where('merchant_id', 8)
    ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
    ->sum('usdt_amount');
$available = bcsub($merchant->deposit_amount, $locked, 6);
echo "保证金: {$merchant->deposit_amount}\n";
echo "锁定中: {$locked}\n";
echo "可用: {$available}\n";
