<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "=== user_payment_methods 表中 user_id=47 的所有记录(含已删除) ===\n";
$methods = DB::table('user_payment_methods')->where('user_id', 47)->get();
echo "总数: " . $methods->count() . "\n";
foreach ($methods as $m) {
    echo json_encode($m, JSON_UNESCAPED_UNICODE) . "\n";
}

echo "\n=== 检查表是否有 soft delete ===\n";
$columns = DB::select("SHOW COLUMNS FROM user_payment_methods");
foreach ($columns as $c) {
    echo "{$c->Field} | {$c->Type} | Null={$c->Null} | Default={$c->Default}\n";
}

echo "\n=== 所有 user_payment_methods 记录数 ===\n";
$total = DB::table('user_payment_methods')->count();
echo "总共: {$total}\n";

$allMethods = DB::table('user_payment_methods')->get();
foreach ($allMethods as $m) {
    echo "id={$m->id} user_id={$m->user_id} type={$m->type} name={$m->account_name} enabled={$m->is_enabled}\n";
}

echo "\n=== 该承兑商(user_id=47)挂单创建时间 ===\n";
$listing = DB::table('merchant_listings')->where('merchant_id', 8)->first();
if ($listing) {
    echo "挂单创建时间: {$listing->created_at}\n";
    echo "挂单 payment_method: {$listing->payment_method}\n";
}
