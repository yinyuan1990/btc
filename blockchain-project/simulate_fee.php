<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Models\ForexPlatform;
use App\Models\Escrow\OtcMerchant;
use App\Services\ConfigService;

echo "============================================\n";
echo "  模拟：买100U，费率1%，全流程推演\n";
echo "============================================\n\n";

// 1. 设置费率
echo "【Step 1】设置费率为 1%\n";
$platform = ForexPlatform::first();
$platform->buy_fee_rate = 1.0;
$platform->sell_fee_rate = 1.0;
$platform->save();
echo "  外汇平台 [{$platform->name}] buy_fee_rate={$platform->buy_fee_rate}%, sell_fee_rate={$platform->sell_fee_rate}%\n";

// 找活跃承兑商
$merchant = OtcMerchant::where('status', 1)->first();
if ($merchant) {
    $merchant->buy_fee_rate = 1.0;
    $merchant->sell_fee_rate = 1.0;
    $merchant->save();
    echo "  承兑商 [ID={$merchant->id}] buy_fee_rate={$merchant->buy_fee_rate}%, sell_fee_rate={$merchant->sell_fee_rate}%\n";
}

echo "\n【Step 2】全局默认费率（对比）\n";
$configService = app(ConfigService::class);
$globalConfig = $configService->getFeeConfig();
echo "  全局 buy_fee_rate={$globalConfig['buy_fee_rate']}%, sell_fee_rate={$globalConfig['sell_fee_rate']}%\n";

// 2. 模拟费率解析
echo "\n【Step 3】费率解析优先级测试\n";
$entityRate = $configService->resolveEntityFeeRate('buy', $merchant->id, $platform->id);
echo "  resolveEntityFeeRate('buy', merchant={$merchant->id}, platform={$platform->id}) = {$entityRate}%\n";

// 外汇平台优先
$platform2 = clone $platform;
echo "  → 外汇平台设了1%，承兑商也设了1% → 用外汇平台的: {$entityRate}%\n";

// 3. 计算手续费
echo "\n【Step 4】计算手续费（100 USDT 买入）\n";
$feeResult = $configService->calculateFee('100', 'buy', $entityRate);
echo "  ┌───────────────────────────────────────\n";
echo "  │ 订单金额:     {$feeResult['amount']} USDT\n";
echo "  │ 费率:         {$feeResult['fee_rate']}%\n";
echo "  │ 手续费:       {$feeResult['fee']} USDT\n";
echo "  │ 实际到账:     {$feeResult['actual_amount']} USDT\n";
echo "  └───────────────────────────────────────\n";

// 4. 合约费率转换
$contractFeeRate = intval($feeResult['fee_rate'] * 100);
echo "\n【Step 5】合约费率（万分比）\n";
echo "  {$feeResult['fee_rate']}% → {$contractFeeRate} / 10000\n";

// 5. 完整资金流向
echo "\n【Step 6】完整资金流向模拟\n";
$price = 7.25;
$usdtAmount = 100;
$cnyAmount = $usdtAmount * $price;
$fee = (float)$feeResult['fee'];
$actualAmount = (float)$feeResult['actual_amount'];

echo "\n";
echo "  ╔══════════════════════════════════════════════╗\n";
echo "  ║          买U资金流向 (100 USDT, 费率1%)       ║\n";
echo "  ╠══════════════════════════════════════════════╣\n";
echo "  ║                                              ║\n";
echo "  ║  外汇会员 ──CNY {$cnyAmount}元──→ 承兑商（银行卡）  ║\n";
echo "  ║                                              ║\n";
echo "  ║  承兑商保证金池                               ║\n";
echo "  ║    扣除: {$usdtAmount} USDT (全额)                   ║\n";
echo "  ║      ├─ {$actualAmount} USDT → 外汇平台钱包          ║\n";
echo "  ║      └─ {$fee} USDT → 平台留存(手续费)          ║\n";
echo "  ║                                              ║\n";
echo "  ╠══════════════════════════════════════════════╣\n";
echo "  ║  各方损益:                                    ║\n";
echo "  ║                                              ║\n";

// 承兑商损益
echo "  ║  承兑商:                                      ║\n";
echo "  ║    - 保证金减少: -{$usdtAmount} USDT                 ║\n";
echo "  ║    + 收到法币: +{$cnyAmount} CNY                  ║\n";
$merchantUsdtValue = $usdtAmount * $price;
echo "  ║    净值: 收{$cnyAmount}CNY 支出{$usdtAmount}U(值{$merchantUsdtValue}CNY) ║\n";
echo "  ║    → 承兑商靠买卖价差获利                      ║\n";
echo "  ║                                              ║\n";

// 外汇平台损益
echo "  ║  外汇平台:                                    ║\n";
echo "  ║    + 收到: {$actualAmount} USDT                      ║\n";
echo "  ║    → 外汇平台靠给会员加价获利                  ║\n";
echo "  ║    （假设给会员报价7.5，会员付750CNY           ║\n";
echo "  ║      平台付725CNY给承兑商，赚差价25CNY）       ║\n";
echo "  ║                                              ║\n";

// 平台损益
echo "  ║  OTC平台:                                     ║\n";
echo "  ║    + 手续费: {$fee} USDT (= {$feeResult['fee_rate']}%)           ║\n";
echo "  ║    → 平台纯利                                 ║\n";
echo "  ║                                              ║\n";
echo "  ╚══════════════════════════════════════════════╝\n";

// 6. DB 变化
echo "\n【Step 7】数据库变化预期\n";
if ($merchant) {
    echo "  承兑商当前保证金: {$merchant->deposit_amount} USDT\n";
    $afterDeposit = bcsub((string)$merchant->deposit_amount, '100', 6);
    echo "  完成后保证金:     {$afterDeposit} USDT  (-100)\n";
}
echo "  escrow_orders.fee = {$feeResult['fee']}\n";
echo "  escrow_orders.actual_amount = 尚未写入（需要在代码中补上）\n";
echo "  链上转账金额: {$actualAmount} USDT (扣费后)\n";

echo "\n============================================\n";
echo "  费率设置完毕，可以在 forex-test.html 创建买单测试\n";
echo "============================================\n";
