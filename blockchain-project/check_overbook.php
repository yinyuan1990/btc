<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OtcMerchant;

$merchant = OtcMerchant::find(8);
echo "=== 承兑商 ID=8 ===\n";
echo "保证金: {$merchant->deposit_amount} USDT\n\n";

// 查所有未完成订单的锁定金额
$lockedUsdt = EscrowOrder::where('merchant_id', 8)
    ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
    ->get();

$totalLocked = '0';
echo "=== 未完成的订单（锁定中）===\n";
foreach ($lockedUsdt as $o) {
    $statusMap = [0 => '待匹配', 1 => '待付款', 2 => '已锁定', 3 => '已付款', 4 => '已完成', 5 => '已取消', 6 => '申诉中'];
    echo "ID={$o->id} | {$o->order_no} | {$o->usdt_amount} USDT | status=" . ($statusMap[$o->status] ?? $o->status) . "\n";
    $totalLocked = bcadd($totalLocked, $o->usdt_amount, 6);
}

echo "\n=== 汇总 ===\n";
echo "保证金总额: {$merchant->deposit_amount} USDT\n";
echo "已锁定金额: {$totalLocked} USDT\n";
$available = bcsub($merchant->deposit_amount, $totalLocked, 6);
echo "可用余额:   {$available} USDT\n";
echo "还能接 100U 的单: " . (bccomp($available, '100', 6) >= 0 ? 'YES' : 'NO') . "\n";
