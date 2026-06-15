<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "=== 修正承兑商 ID=8 历史保证金 ===\n\n";

// 查出所有已完成的买入订单（这些应该扣减 deposit_amount）
$completedBuys = DB::table('escrow_orders')
    ->where('merchant_id', 8)
    ->where('order_type', 1) // 买入
    ->where('status', 3) // 已完成
    ->get(['id', 'order_no', 'usdt_amount', 'fee', 'completed_at']);

$totalToDeduct = '0';
foreach ($completedBuys as $o) {
    echo "  已完成买入订单 #{$o->id} [{$o->order_no}] {$o->usdt_amount} USDT (completed: {$o->completed_at})\n";
    $totalToDeduct = bcadd($totalToDeduct, $o->usdt_amount, 6);
}

// 查出所有已完成的卖入订单（这些应该增加 deposit_amount）
$completedSells = DB::table('escrow_orders')
    ->where('merchant_id', 8)
    ->where('order_type', 2) // 卖出
    ->where('status', 3) // 已完成
    ->where('source', 'forex') // 外汇卖U才增加承兑商余额
    ->get(['id', 'order_no', 'usdt_amount', 'fee', 'completed_at']);

$totalToAdd = '0';
foreach ($completedSells as $o) {
    // 扣费后的金额增加给承兑商
    $fee = $o->fee ?: '0';
    $actual = bcsub($o->usdt_amount, $fee, 6);
    echo "  已完成卖出订单 #{$o->id} [{$o->order_no}] actual={$actual} USDT\n";
    $totalToAdd = bcadd($totalToAdd, $actual, 6);
}

$merchant = DB::table('otc_merchants')->where('id', 8)->first();
$currentDeposit = $merchant->deposit_amount;
echo "\n  当前 deposit_amount: {$currentDeposit}\n";
echo "  应扣减（已完成买入）: -{$totalToDeduct}\n";
echo "  应增加（已完成卖出）: +{$totalToAdd}\n";

$corrected = bcsub($currentDeposit, $totalToDeduct, 6);
$corrected = bcadd($corrected, $totalToAdd, 6);
echo "  修正后: {$corrected}\n\n";

if (bccomp($corrected, $currentDeposit, 6) !== 0) {
    DB::table('otc_merchants')
        ->where('id', 8)
        ->update(['deposit_amount' => $corrected]);
    echo "  [OK] deposit_amount 已修正: {$currentDeposit} → {$corrected}\n";
} else {
    echo "  [SKIP] 无需修正\n";
}

// 同时修正订单 #58 的 fee 字段（旧代码未写入）
$order58 = DB::table('escrow_orders')->where('id', 58)->first();
if ($order58 && $order58->fee == 0 && $order58->status == 3) {
    // 当时全局费率 0.1%（部署修复前的默认）
    echo "\n  订单 #58 fee=0，但当时应该有手续费。由于是旧代码处理的，标记为0（历史遗留）。\n";
}
