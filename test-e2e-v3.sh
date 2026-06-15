#!/bin/bash
echo "=== E2E: 链上锁定测试 (用不同买家) ==="

docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

// 找一个非 merchant #8 (user_id=47) 的用户
$users = App\Models\User::where("user_id", "!=", 47)->limit(3)->get(["user_id", "username"]);
echo "Available buyers:" . PHP_EOL;
foreach ($users as $u) echo "  user_id={$u->user_id} ({$u->username})" . PHP_EOL;

$buyerId = $users->first()->user_id;
echo PHP_EOL . "Using buyer: user_id={$buyerId}" . PHP_EOL;

$blockchain = App\Services\Blockchain\BlockchainServiceFactory::create();
$platformAddr = config("blockchain.tron.platform_address");
$b = $blockchain->getMerchantBalance($platformAddr);
echo "Contract: available=" . bcdiv(($b["available"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;

echo PHP_EOL . "--- createBuyOrderByConditions ---" . PHP_EOL;
try {
    $service = app(App\Services\Escrow\EscrowOrderService::class);
    $order = $service->createBuyOrderByConditions($buyerId, "100", "700", "bank");
    $order->refresh();
    echo "Order #" . $order->id . " (" . $order->order_no . ")" . PHP_EOL;
    echo "Status: " . $order->status . " (1=LOCKED)" . PHP_EOL;
    echo "chain_tx_hash: " . ($order->chain_tx_hash ?? "NULL") . PHP_EOL;
    echo "pay_type: " . ($order->pay_type ?? "null") . PHP_EOL;

    if ($order->chain_tx_hash) {
        echo PHP_EOL . "=== 链上锁定成功! ===" . PHP_EOL;
        echo "TxHash: " . $order->chain_tx_hash . PHP_EOL;
        echo "https://shasta.tronscan.org/#/transaction/" . $order->chain_tx_hash . PHP_EOL;
    }

    sleep(5);
    $bAfter = $blockchain->getMerchantBalance($platformAddr);
    echo PHP_EOL . "Contract after lock: available=" . bcdiv(($bAfter["available"] ?? "0"), "1000000", 2) . " locked=" . bcdiv(($bAfter["locked"] ?? "0"), "1000000", 2) . PHP_EOL;

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}
'
