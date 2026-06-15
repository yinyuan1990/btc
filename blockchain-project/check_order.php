<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 查订单
$order = DB::table('escrow_orders')->where('order_no', 'OTC202604191305055210')->first();
if (!$order) { die("Order not found\n"); }

echo "=== 订单信息 ===\n";
echo "ID: {$order->id}\n";
echo "订单号: {$order->order_no}\n";
echo "类型: " . ($order->order_type == 1 ? '买U' : '卖U') . "\n";
echo "USDT: {$order->usdt_amount}\n";
echo "CNY: {$order->cny_amount}\n";
echo "状态: {$order->status}\n";
echo "来源: {$order->source}\n";
echo "forex_order_id: {$order->forex_order_id}\n";
echo "forex_platform_id: {$order->forex_platform_id}\n";
echo "merchant_id: {$order->merchant_id}\n";
echo "pay_type: {$order->pay_type}\n";
echo "created_at: {$order->created_at}\n\n";

// 查匹配的承兑商
$merchant = DB::table('otc_merchants')->where('id', $order->merchant_id)->first();
if ($merchant) {
    echo "=== 匹配的承兑商 ===\n";
    echo "ID: {$merchant->id}\n";
    echo "deposit_amount: {$merchant->deposit_amount}\n";
    echo "status: {$merchant->status}\n\n";
}

// 查匹配的挂单
echo "=== 该承兑商的活跃挂单 ===\n";
$listings = DB::table('merchant_listings')
    ->where('merchant_id', $order->merchant_id)
    ->get();
foreach ($listings as $l) {
    echo "ListingID={$l->id} type={$l->type} price={$l->price} min={$l->min_amount} max={$l->max_amount} available={$l->available_amount} status={$l->status} payment={$l->payment_method}\n";
}

// 查所有活跃挂单的上下限
echo "\n=== 所有活跃卖U挂单(type=2)的限额 ===\n";
$allSellListings = DB::table('merchant_listings')
    ->where('type', 2)
    ->where('status', 1)
    ->get();
foreach ($allSellListings as $l) {
    echo "ListingID={$l->id} merchant={$l->merchant_id} min={$l->min_amount} max={$l->max_amount} available={$l->available_amount} price={$l->price} payment={$l->payment_method}\n";
}
