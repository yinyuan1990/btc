#!/bin/bash
echo "=== 检查并恢复挂单 ==="
docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

$listings = App\Models\Escrow\MerchantListing::all();
echo "Total listings: " . $listings->count() . PHP_EOL;
foreach ($listings as $l) {
    echo "Listing #{$l->id}: type={$l->type} status={$l->status} payment={$l->payment_method} available={$l->available_amount} total={$l->total_amount} min={$l->min_amount} max={$l->max_amount}" . PHP_EOL;
}

// 检查是否有测试订单占用了金额
$activeOrders = App\Models\Escrow\EscrowOrder::whereNotIn("status", [3,4])->get();
echo PHP_EOL . "Active orders: " . $activeOrders->count() . PHP_EOL;
foreach ($activeOrders as $o) {
    echo "Order #{$o->id}: status={$o->status} usdt={$o->usdt_amount} merchant_id={$o->merchant_id}" . PHP_EOL;
}

// 取消所有测试订单并恢复挂单
foreach ($activeOrders as $o) {
    if ($o->status == 4) continue;
    $o->status = 4;
    $o->cancelled_at = now();
    $o->save();
    echo "Cancelled order #{$o->id}" . PHP_EOL;
}

// 恢复所有挂单的 available_amount
foreach ($listings as $l) {
    if ($l->available_amount != $l->total_amount) {
        $l->available_amount = $l->total_amount;
        $l->save();
        echo "Restored listing #{$l->id} available_amount to {$l->total_amount}" . PHP_EOL;
    }
}

echo PHP_EOL . "--- After fix ---" . PHP_EOL;
$listings = App\Models\Escrow\MerchantListing::all();
foreach ($listings as $l) {
    echo "Listing #{$l->id}: status={$l->status} available={$l->available_amount}" . PHP_EOL;
}
'
