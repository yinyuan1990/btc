#!/bin/bash
echo "=== 清理测试订单 ==="
docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

// Cancel test order #52
$order = App\Models\Escrow\EscrowOrder::find(52);
if ($order && $order->status != 4) {
    $order->status = 4;
    $order->cancelled_at = now();
    $order->save();
    echo "Cancelled order #52" . PHP_EOL;
}

// Restore listing #19
$l = App\Models\Escrow\MerchantListing::find(19);
if ($l) {
    $l->available_amount = 5000;
    $l->save();
    echo "Restored listing #19" . PHP_EOL;
}

echo "Done" . PHP_EOL;
'
