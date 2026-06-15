#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

\$u = \App\Models\User::where('username', '13838883888')->orWhere('phone', '13838883888')->first();
if (\$u) {
    echo 'FOUND: user_id=' . \$u->user_id . ' username=' . \$u->username . ' phone=' . \$u->phone . ' status=' . \$u->status . ' created=' . \$u->created_at . PHP_EOL;
} else {
    echo 'NOT FOUND: 13838883888 not registered' . PHP_EOL;
}
"
