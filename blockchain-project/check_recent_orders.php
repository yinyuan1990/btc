<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "=== 最近10笔订单 ===\n";
$orders = DB::table('escrow_orders')->orderByDesc('id')->limit(10)->get();
foreach ($orders as $o) {
    $typeStr = $o->order_type == 1 ? '买U' : '卖U';
    $statusMap = [0 => '待匹配', 1 => '待付款', 2 => '已锁定', 3 => '已付款', 4 => '已完成', 5 => '已取消', 6 => '申诉中'];
    $statusStr = $statusMap[$o->status] ?? "未知({$o->status})";
    echo "ID={$o->id} | {$o->order_no} | {$typeStr} | {$o->usdt_amount} USDT | {$statusStr} | source={$o->source} | forex_platform={$o->forex_platform_id} | merchant={$o->merchant_id} | created={$o->created_at}\n";
}

echo "\n=== 订单 #56 详情 ===\n";
$o56 = DB::table('escrow_orders')->where('id', 56)->first();
if ($o56) {
    echo json_encode($o56, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
}
