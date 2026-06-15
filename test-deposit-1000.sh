#!/bin/bash
echo "=== 测试 1000 USDT 合约充值 ==="

docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

$blockchain = App\Services\Blockchain\BlockchainServiceFactory::create();
$platformAddr = config("blockchain.tron.platform_address");

echo "Platform USDT: " . bcdiv($blockchain->getUSDTBalance($platformAddr), "1000000", 2) . " USDT" . PHP_EOL;

echo PHP_EOL . "--- Step 1: approve 1000 USDT ---" . PHP_EOL;
$r1 = $blockchain->approveUsdtToEscrow("1000");
echo "success: " . ($r1["success"] ? "true" : "false") . PHP_EOL;
echo "txHash: " . ($r1["txHash"] ?? "null") . PHP_EOL;
if (!$r1["success"]) { echo "error: " . $r1["error"] . PHP_EOL; exit(1); }

echo PHP_EOL . "等待 6 秒..." . PHP_EOL;
sleep(6);

echo PHP_EOL . "--- Step 2: depositMerchant 1000 USDT ---" . PHP_EOL;
$r2 = $blockchain->depositMerchantPool("1000");
echo "success: " . ($r2["success"] ? "true" : "false") . PHP_EOL;
echo "txHash: " . ($r2["txHash"] ?? "null") . PHP_EOL;
if (!$r2["success"]) { echo "error: " . $r2["error"] . PHP_EOL; exit(1); }

echo PHP_EOL . "等待 8 秒..." . PHP_EOL;
sleep(8);

echo PHP_EOL . "--- 查询合约池余额 ---" . PHP_EOL;
$b = $blockchain->getMerchantBalance($platformAddr);
echo "total=" . bcdiv(($b["total"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;
echo "locked=" . bcdiv(($b["locked"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;
echo "available=" . bcdiv(($b["available"] ?? "0"), "1000000", 2) . " USDT" . PHP_EOL;

echo "Platform USDT after: " . bcdiv($blockchain->getUSDTBalance($platformAddr), "1000000", 2) . " USDT" . PHP_EOL;
echo "Contract held: " . bcdiv($blockchain->getContractBalance(), "1000000", 2) . " USDT" . PHP_EOL;

echo PHP_EOL . "=== 完成 ===" . PHP_EOL;
'
