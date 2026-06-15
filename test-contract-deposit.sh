#!/bin/bash
echo "=== 测试合约充值方法 ==="

docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

$blockchain = App\Services\Blockchain\BlockchainServiceFactory::create();
echo "Service: " . get_class($blockchain) . PHP_EOL;

// 1. 查询平台地址的合约池余额（充值前）
$platformAddr = config("blockchain.tron.platform_address");
echo "Platform address: " . $platformAddr . PHP_EOL;

$balance = $blockchain->getMerchantBalance($platformAddr);
echo "Before: total=" . ($balance["total"] ?? 0) . " locked=" . ($balance["locked"] ?? 0) . " available=" . ($balance["available"] ?? 0) . PHP_EOL;

// 2. 查询平台钱包 USDT 余额
$usdtBalance = $blockchain->getUSDTBalance($platformAddr);
echo "Platform USDT balance (sun): " . $usdtBalance . PHP_EOL;
echo "Platform USDT balance: " . bcdiv($usdtBalance, "1000000", 6) . " USDT" . PHP_EOL;

// 3. 先测试 approve (用一个小金额)
echo PHP_EOL . "--- Step 1: approveUsdtToEscrow(100) ---" . PHP_EOL;
$approveResult = $blockchain->approveUsdtToEscrow("100");
echo "approve success: " . ($approveResult["success"] ? "true" : "false") . PHP_EOL;
echo "approve txHash: " . ($approveResult["txHash"] ?? "null") . PHP_EOL;
echo "approve error: " . ($approveResult["error"] ?? "null") . PHP_EOL;

if ($approveResult["success"]) {
    echo PHP_EOL . "--- Step 2: depositMerchantPool(100) ---" . PHP_EOL;
    sleep(5); // 等待 approve 上链确认
    $depositResult = $blockchain->depositMerchantPool("100");
    echo "deposit success: " . ($depositResult["success"] ? "true" : "false") . PHP_EOL;
    echo "deposit txHash: " . ($depositResult["txHash"] ?? "null") . PHP_EOL;
    echo "deposit error: " . ($depositResult["error"] ?? "null") . PHP_EOL;

    if ($depositResult["success"]) {
        echo PHP_EOL . "--- 充值后查询合约池余额 ---" . PHP_EOL;
        sleep(5);
        $balanceAfter = $blockchain->getMerchantBalance($platformAddr);
        echo "After: total=" . ($balanceAfter["total"] ?? 0) . " locked=" . ($balanceAfter["locked"] ?? 0) . " available=" . ($balanceAfter["available"] ?? 0) . PHP_EOL;
        echo PHP_EOL . "=== 合约充值测试完成 ===" . PHP_EOL;
    }
} else {
    echo "approve failed, skipping deposit" . PHP_EOL;
}
'
