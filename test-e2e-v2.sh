#!/bin/bash
echo "=== E2E 测试：订单创建 + 链上锁定 ==="

docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

// 恢复 listing #19
$l = App\Models\Escrow\MerchantListing::find(19);
if ($l) {
    $l->available_amount = 5000;
    $l->save();
    echo "Listing #19 restored: available=5000, status={$l->status}, payment={$l->payment_method}, price={$l->price}" . PHP_EOL;
    echo "Merchant: #" . $l->merchant_id . PHP_EOL;
}

$blockchain = App\Services\Blockchain\BlockchainServiceFactory::create();
$platformAddr = config("blockchain.tron.platform_address");

$b = $blockchain->getMerchantBalance($platformAddr);
echo "Contract pool: available=" . bcdiv(($b["available"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;

echo PHP_EOL . "--- 创建买单 (100 USDT) ---" . PHP_EOL;
try {
    $service = app(App\Services\Escrow\EscrowOrderService::class);
    $order = $service->createBuyOrderByConditions(47, "100", "700", "bank");
    $order->refresh();
    echo "Order #" . $order->id . " (" . $order->order_no . ")" . PHP_EOL;
    echo "Status: " . $order->status . " (1=LOCKED)" . PHP_EOL;
    echo "chain_tx_hash: " . ($order->chain_tx_hash ?? "NULL") . PHP_EOL;
    echo "merchant_id: " . $order->merchant_id . PHP_EOL;
    echo "usdt_amount: " . $order->usdt_amount . PHP_EOL;
    echo "cny_amount: " . $order->cny_amount . PHP_EOL;
    echo "pay_type: " . ($order->pay_type ?? "null") . PHP_EOL;

    if ($order->chain_tx_hash && $order->chain_tx_hash !== "NULL") {
        echo PHP_EOL . "=== SUCCESS: 链上锁定成功 ===" . PHP_EOL;
        echo "TxHash: " . $order->chain_tx_hash . PHP_EOL;
    } else {
        echo PHP_EOL . "*** 仅DB锁定 ***" . PHP_EOL;
    }

    sleep(5);
    $bAfter = $blockchain->getMerchantBalance($platformAddr);
    echo PHP_EOL . "Contract after: available=" . bcdiv(($bAfter["available"] ?? "0"), "1000000", 2) . " locked=" . bcdiv(($bAfter["locked"] ?? "0"), "1000000", 2) . PHP_EOL;

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}
'
