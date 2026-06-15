<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "=== usdt_withdrawals ===\n";
try {
    $cols = DB::select('SHOW COLUMNS FROM usdt_withdrawals');
    foreach ($cols as $c) echo "{$c->Field}: {$c->Type}\n";
} catch (\Exception $e) {
    echo "表不存在: {$e->getMessage()}\n";
}

echo "\n=== otc_merchants 余额字段 ===\n";
$merchant = \App\Models\Escrow\OtcMerchant::find(8);
if ($merchant) {
    echo "deposit_amount: {$merchant->deposit_amount}\n";
    echo "user_id: {$merchant->user_id}\n";
    $user = \App\Models\User::find($merchant->user_id);
    if ($user) {
        echo "user.usdt_balance: " . ($user->usdt_balance ?? 'N/A') . "\n";
        echo "user.cny_balance: " . ($user->cny_balance ?? 'N/A') . "\n";
    }
}

echo "\n=== withdraw_orders 表 ===\n";
try {
    $cols = DB::select('SHOW COLUMNS FROM withdraw_orders');
    foreach ($cols as $c) echo "{$c->Field}: {$c->Type}\n";
} catch (\Exception $e) {
    echo "表不存在\n";
}
