<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "=== 承兑商 ID=8 保证金情况 ===\n";
$m = DB::table('otc_merchants')->where('id', 8)->first();
echo "deposit_amount: {$m->deposit_amount}\n";
echo "user_id: {$m->user_id}\n\n";

echo "=== 该承兑商所有订单 ===\n";
$orders = DB::table('escrow_orders')
    ->where('merchant_id', 8)
    ->orderBy('id')
    ->get(['id','order_no','order_type','usdt_amount','cny_amount','fee','actual_amount','status','source','completed_at','created_at']);

foreach ($orders as $o) {
    $typeStr = $o->order_type == 1 ? '买入' : '卖出';
    $statusMap = [0=>'待匹配',1=>'待付款',2=>'已锁定',3=>'已完成',4=>'已取消',5=>'仲裁'];
    $statusStr = $statusMap[$o->status] ?? "未知({$o->status})";
    echo "  #{$o->id} [{$o->order_no}] {$typeStr} {$o->usdt_amount}U "
        . "fee={$o->fee} actual={$o->actual_amount} "
        . "status={$statusStr} source={$o->source} "
        . "completed={$o->completed_at}\n";
}

echo "\n=== 并发安全检查 ===\n";

// 检查 ForexApiController 匹配时是否用了锁
echo "\n检查 ForexApiController createBuyOrder 匹配逻辑中的锁:\n";
$file = file_get_contents(__DIR__ . '/app/Http/Controllers/Api/ForexApiController.php');
if (strpos($file, 'lockForUpdate') !== false) {
    echo "  [OK] ForexApiController 有 lockForUpdate\n";
} else {
    echo "  [WARN] ForexApiController 没有 lockForUpdate — 并发不安全!\n";
}

// 检查 EscrowOrderService 匹配
$file2 = file_get_contents(__DIR__ . '/app/Services/Escrow/EscrowOrderService.php');
if (strpos($file2, 'lockForUpdate') !== false) {
    echo "  [OK] EscrowOrderService 有 lockForUpdate\n";
} else {
    echo "  [WARN] EscrowOrderService 没有 lockForUpdate\n";
}

// 检查保证金扣减是否在事务内
echo "\n检查 createBuyOrder 是否在 DB::transaction 内:\n";
preg_match_all('/DB::transaction|beginTransaction/', $file, $txMatches);
echo "  ForexApiController 事务调用次数: " . count($txMatches[0]) . "\n";

// 外汇池余额检查
echo "\n=== 外汇平台池余额 ===\n";
$platforms = DB::table('forex_platforms')->get(['id','name','pool_balance','total_deposited']);
foreach ($platforms as $p) {
    echo "  [{$p->name}] pool_balance={$p->pool_balance} total_deposited={$p->total_deposited}\n";
}
