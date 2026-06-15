#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project

echo "=== Fix existing pending orders that have merchant_id ==="
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

\$updated = \DB::table('escrow_orders')
    ->where('status', 0)
    ->whereNotNull('merchant_id')
    ->where('merchant_id', '>', 0)
    ->update(['status' => 1, 'locked_at' => now()]);
echo 'Updated ' . \$updated . ' orders from PENDING to LOCKED' . PHP_EOL;

\$orders = \DB::table('escrow_orders')->orderBy('id', 'desc')->limit(5)->get(['id','order_no','member_id','merchant_id','status','locked_at']);
foreach(\$orders as \$o) {
    echo 'id=' . \$o->id . ' merchant_id=' . \$o->merchant_id . ' status=' . \$o->status . ' locked_at=' . \$o->locked_at . PHP_EOL;
}
"
