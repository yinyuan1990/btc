#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo 'config(app.sms_test_mode)=' . var_export(config('app.sms_test_mode'), true) . PHP_EOL;
echo 'config_cached=' . var_export(file_exists('/var/www/html/bootstrap/cache/config.php'), true) . PHP_EOL;
"
