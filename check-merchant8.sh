#!/bin/bash
echo "=== 查看 merchant #8 (user_id=47) 状态 ==="

docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

$m = App\Models\Escrow\OtcMerchant::find(8);
echo "=== Merchant #8 ===" . PHP_EOL;
echo "user_id: " . $m->user_id . PHP_EOL;
echo "status: " . $m->status . " (1=ACTIVE)" . PHP_EOL;
echo "kyc_status: " . $m->kyc_status . PHP_EOL;
echo "global_switch: " . $m->global_switch_status . PHP_EOL;
echo "deposit_amount: " . $m->deposit_amount . " USDT" . PHP_EOL;
echo "deposit_tx_hash: " . ($m->deposit_tx_hash ?? "NULL") . PHP_EOL;
echo "wallet_address: " . ($m->wallet_address ?? "NULL") . PHP_EOL;
echo "real_name: " . ($m->real_name ?? "NULL") . PHP_EOL;

echo PHP_EOL . "=== 所有承兑商保证金汇总 ===" . PHP_EOL;
$merchants = App\Models\Escrow\OtcMerchant::where("status", 1)->get();
$totalDeposit = "0";
foreach ($merchants as $merchant) {
    echo "Merchant #{$merchant->id} (user={$merchant->user_id}): deposit={$merchant->deposit_amount} USDT, status={$merchant->status}" . PHP_EOL;
    $totalDeposit = bcadd($totalDeposit, (string)$merchant->deposit_amount, 6);
}
echo "所有活跃承兑商保证金总计: " . $totalDeposit . " USDT" . PHP_EOL;

echo PHP_EOL . "=== 合约池 & 钱包余额 ===" . PHP_EOL;
$blockchain = App\Services\Blockchain\BlockchainServiceFactory::create();
$platformAddr = config("blockchain.tron.platform_address");

$pool = $blockchain->getMerchantBalance($platformAddr);
echo "合约池 total: " . bcdiv(($pool["total"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;
echo "合约池 locked: " . bcdiv(($pool["locked"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;
echo "合约池 available: " . bcdiv(($pool["available"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;

$walletUsdt = $blockchain->getUSDTBalance($platformAddr);
echo "平台钱包 USDT: " . bcdiv($walletUsdt, "1000000", 2) . " USDT" . PHP_EOL;

$contractHeld = $blockchain->getContractBalance();
echo "合约持有 USDT: " . bcdiv($contractHeld, "1000000", 2) . " USDT" . PHP_EOL;
'
