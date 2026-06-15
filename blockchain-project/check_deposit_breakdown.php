<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\OtcMerchant;
use Illuminate\Support\Facades\DB;

$statusMap = [0 => '待审核', 1 => '正常', 2 => '拒绝', 3 => '冻结', 4 => '注销'];

echo "=== 承兑商保证金分布 ===\n";
$groups = OtcMerchant::selectRaw('status, COUNT(*) as cnt, SUM(deposit_amount) as total')
    ->groupBy('status')
    ->get();

foreach ($groups as $g) {
    echo sprintf("状态[%d] %s: %d人, 保证金合计 %.2f USDT\n",
        $g->status, $statusMap[$g->status] ?? '未知', $g->cnt, $g->total);
}

echo "\n=== 所有承兑商明细 ===\n";
$merchants = OtcMerchant::orderBy('id')->get(['id', 'user_id', 'status', 'deposit_amount', 'deposit_tx_hash', 'wallet_address']);
foreach ($merchants as $m) {
    $hasHash = $m->deposit_tx_hash ? 'Y' : 'N';
    echo sprintf("#%d | user=%d | status=%d(%s) | deposit=%.2f | tx_hash=%s | wallet=%s\n",
        $m->id, $m->user_id, $m->status, $statusMap[$m->status] ?? '?',
        $m->deposit_amount, $hasHash, $m->wallet_address ?: '-');
}

echo "\n总计(全部): " . OtcMerchant::sum('deposit_amount') . " USDT\n";
echo "总计(仅正常): " . OtcMerchant::where('status', 1)->sum('deposit_amount') . " USDT\n";
echo "总计(有tx_hash): " . OtcMerchant::whereNotNull('deposit_tx_hash')->where('deposit_tx_hash', '!=', '')->sum('deposit_amount') . " USDT\n";
