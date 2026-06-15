<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$orders = DB::table('escrow_orders')
    ->select('id', 'order_no', 'status', 'usdt_amount', 'fee', 'actual_amount', 'chain_tx_hash', 'forex_wallet', 'forex_platform_id')
    ->whereNotNull('forex_platform_id')
    ->orderByDesc('id')
    ->limit(10)
    ->get();

echo "=== 最近外汇订单 ===\n";
foreach ($orders as $o) {
    echo sprintf(
        "#%d | %s | status=%d | usdt=%.2f | fee=%s | actual=%s | hash=%s | wallet=%s | platform=%s\n",
        $o->id,
        $o->order_no,
        $o->status,
        $o->usdt_amount,
        $o->fee ?: 'NULL',
        $o->actual_amount ?: 'NULL',
        $o->chain_tx_hash ?: 'NULL',
        $o->forex_wallet ?: 'NULL',
        $o->forex_platform_id ?: 'NULL'
    );
}
