<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "=== user_payments 表 user_id=47 ===\n";
$rows = DB::table('user_payments')->where('user_id', 47)->get();
foreach ($rows as $r) {
    echo "id={$r->id} pay_type={$r->pay_type} real_name={$r->real_name} card_no={$r->card_no} bank=" . ($r->bank_name ?? 'null') . " status={$r->status}\n";
}

echo "\n=== pay_type 与 listing payment_method 的映射 ===\n";
echo "listing payment_method='bank' 对应 user_payments pay_type='bank_card'\n";
echo "listing payment_method='alipay' 对应 user_payments pay_type='alipay'\n";
echo "listing payment_method='wechat' 对应 user_payments pay_type='wechat'\n";
