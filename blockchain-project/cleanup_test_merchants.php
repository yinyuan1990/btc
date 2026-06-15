<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\EscrowOrder;
use Illuminate\Support\Facades\DB;

$statusMap = [0 => '待审核', 1 => '正常', 2 => '拒绝', 3 => '冻结', 4 => '注销'];

// 找出无链上哈希的承兑商（测试数据）
$fakeMerchants = OtcMerchant::where(function ($q) {
        $q->whereNull('deposit_tx_hash')->orWhere('deposit_tx_hash', '');
    })
    ->get();

echo "=== 待清理的测试承兑商 ===\n";
foreach ($fakeMerchants as $m) {
    $orderCount = EscrowOrder::where('merchant_id', $m->id)->count();
    echo sprintf("#%d | user=%d | status=%d(%s) | deposit=%.2f | wallet=%s | 关联订单=%d笔\n",
        $m->id, $m->user_id, $m->status, $statusMap[$m->status] ?? '?',
        $m->deposit_amount, $m->wallet_address, $orderCount);
}

echo "\n--- 开始冻结 ---\n";
DB::beginTransaction();
try {
    $frozenCount = 0;
    foreach ($fakeMerchants as $m) {
        $hasActiveOrders = EscrowOrder::where('merchant_id', $m->id)
            ->whereNotIn('status', [
                EscrowOrder::STATUS_COMPLETED,
                EscrowOrder::STATUS_CANCELLED,
            ])
            ->exists();

        if ($hasActiveOrders) {
            echo "#$m->id 有未完成订单，跳过\n";
            continue;
        }

        $oldStatus = $m->status;
        $m->status = OtcMerchant::STATUS_FROZEN;
        $m->deposit_amount = 0;
        $m->admin_note = '系统清理：无链上保证金哈希，测试数据冻结';
        $m->save();

        $frozenCount++;
        echo sprintf("#%d 已冻结 (原状态=%d, 保证金归零)\n", $m->id, $oldStatus);
    }

    DB::commit();
    echo "\n完成！共冻结 $frozenCount 个测试承兑商\n";
} catch (\Exception $e) {
    DB::rollBack();
    echo "失败：" . $e->getMessage() . "\n";
}

// 最终状态
echo "\n=== 清理后保证金汇总 ===\n";
$totalAll = OtcMerchant::sum('deposit_amount');
$totalActive = OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)->sum('deposit_amount');
$totalVerified = OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)
    ->whereNotNull('deposit_tx_hash')
    ->where('deposit_tx_hash', '!=', '')
    ->sum('deposit_amount');
$activeCount = OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)->count();

echo "全部合计: $totalAll USDT\n";
echo "活跃合计: $totalActive USDT ($activeCount 人)\n";
echo "已验证合计: $totalVerified USDT\n";
