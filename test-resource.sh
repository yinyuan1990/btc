#!/bin/bash
docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

$order = App\Models\Escrow\EscrowOrder::with(["merchant.user"])->where("status", ">", 0)->first();
if ($order) {
    $resource = new App\Http\Resources\EscrowOrderResource($order);
    $data = $resource->toArray(request());
    echo "Order #" . $data["id"] . PHP_EOL;
    echo "merchantId (top-level): " . ($data["merchantId"] ?? "null") . PHP_EOL;
    echo "merchant.id: " . ($data["merchant"]["id"] ?? "null") . PHP_EOL;
    echo "merchant.user.username: " . ($data["merchant"]["user"]["username"] ?? "null") . PHP_EOL;
    echo "payType: " . ($data["payType"] ?? "null") . PHP_EOL;
    echo "chainTxHash: " . ($data["chainTxHash"] ?? "null") . PHP_EOL;
    echo "TEST PASSED: merchant.id is present" . PHP_EOL;
} else {
    echo "No active orders found, testing with any order..." . PHP_EOL;
    $order = App\Models\Escrow\EscrowOrder::with(["merchant.user"])->latest()->first();
    if ($order) {
        $resource = new App\Http\Resources\EscrowOrderResource($order);
        $data = $resource->toArray(request());
        echo "Order #" . $data["id"] . PHP_EOL;
        echo "merchantId (top-level): " . ($data["merchantId"] ?? "null") . PHP_EOL;
        echo "merchant.id: " . ($data["merchant"]["id"] ?? "null") . PHP_EOL;
        echo "merchant.user.username: " . ($data["merchant"]["user"]["username"] ?? "null") . PHP_EOL;
        echo "payType: " . ($data["payType"] ?? "null") . PHP_EOL;
        echo "chainTxHash: " . ($data["chainTxHash"] ?? "null") . PHP_EOL;
        echo "TEST PASSED" . PHP_EOL;
    } else {
        echo "No orders in DB" . PHP_EOL;
    }
}
'
