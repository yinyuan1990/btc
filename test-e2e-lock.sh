#!/bin/bash
echo "=== 端到端测试：创建买单 + 链上锁定 ==="

docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

$blockchain = App\Services\Blockchain\BlockchainServiceFactory::create();
$platformAddr = config("blockchain.tron.platform_address");

echo "--- 锁定前合约余额 ---" . PHP_EOL;
$b = $blockchain->getMerchantBalance($platformAddr);
echo "available=" . bcdiv(($b["available"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;

echo PHP_EOL . "--- 创建买单 (100 USDT, ~700 CNY) ---" . PHP_EOL;
try {
    $service = app(App\Services\Escrow\EscrowOrderService::class);
    $order = $service->createBuyOrderByConditions(47, "100", "700", "bank");
    echo "Order created: #" . $order->id . " (" . $order->order_no . ")" . PHP_EOL;
    echo "Status: " . $order->status . PHP_EOL;
    echo "chain_tx_hash: " . ($order->chain_tx_hash ?? "null") . PHP_EOL;
    echo "merchant_id: " . $order->merchant_id . PHP_EOL;
    echo "locked_at: " . ($order->locked_at ?? "null") . PHP_EOL;

    if ($order->chain_tx_hash) {
        echo PHP_EOL . "*** 链上锁定成功！TxHash: " . $order->chain_tx_hash . " ***" . PHP_EOL;
    } else {
        echo PHP_EOL . "*** 仅DB锁定（无chain_tx_hash）***" . PHP_EOL;
    }

    echo PHP_EOL . "--- 锁定后合约余额 ---" . PHP_EOL;
    sleep(5);
    $bAfter = $blockchain->getMerchantBalance($platformAddr);
    echo "available=" . bcdiv(($bAfter["available"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;
    echo "locked=" . bcdiv(($bAfter["locked"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}
'
