#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project

echo "=== EscrowOrderService - createBuyOrderByConditions filter ==="
docker compose exec -T php grep -n 'deposit_amount\|user_id.*!=\|memberId' app/Services/Escrow/EscrowOrderService.php | head -20

echo ""
echo "=== C2CController - getBestListing filter ==="
docker compose exec -T php grep -n 'deposit_amount\|excludeUserId\|user_id.*!=' app/Http/Controllers/Api/Escrow/C2CController.php

echo ""
echo "=== Check recent orders ==="
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$orders = \DB::table('escrow_orders')->orderBy('id', 'desc')->limit(5)->get();
foreach(\$orders as \$o) {
    echo 'order_id='.\$o->id.' member_id='.\$o->member_id.' merchant_id='.\$o->merchant_id.' usdt='.\$o->usdt_amount.' cny='.\$o->cny_amount.' status='.\$o->status.' created='.\$o->created_at.PHP_EOL;
}
if(\$orders->count() == 0) echo 'NO ORDERS FOUND'.PHP_EOL;
"

echo ""
echo "=== Check all users ==="
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$users = \DB::table('users')->orderBy('user_id', 'desc')->limit(10)->get(['user_id','username','phone','user_identity','created_at']);
foreach(\$users as \$u) {
    echo 'user_id='.\$u->user_id.' username='.\$u->username.' identity='.\$u->user_identity.' created='.\$u->created_at.PHP_EOL;
}
"
