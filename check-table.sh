#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Check table ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo Illuminate\Support\Facades\Schema::hasTable('platform_payment_accounts') ? 'TABLE EXISTS' : 'TABLE NOT FOUND';
echo PHP_EOL;
"
