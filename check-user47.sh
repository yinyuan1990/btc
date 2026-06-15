#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$u = \App\Models\User::where('user_id', 47)->first();
echo 'id=' . \$u->id . ' user_id=' . \$u->user_id . ' username=' . \$u->username . PHP_EOL;
\$m = \App\Models\Escrow\OtcMerchant::where('user_id', 47)->first();
if(\$m) { echo 'merchant_id=' . \$m->id . ' merchant_user_id=' . \$m->user_id . ' status=' . \$m->status . ' deposit=' . \$m->deposit_amount . PHP_EOL; }
echo 'User primaryKey=' . (new \App\Models\User)->getKeyName() . PHP_EOL;
\$listings = \DB::table('otc_merchant_listings')->where('status', 1)->get();
echo 'Active listings count=' . \$listings->count() . PHP_EOL;
foreach(\$listings as \$l) {
    echo 'listing_id=' . \$l->id . ' merchant_id=' . \$l->merchant_id . ' type=' . \$l->type . ' price=' . \$l->price . ' min=' . \$l->min_amount . ' max=' . \$l->max_amount . ' avail=' . \$l->available_amount . PHP_EOL;
}
"
