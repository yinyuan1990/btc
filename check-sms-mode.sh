#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project

echo "=== .env SMS_TEST_MODE ==="
docker compose exec -T php grep -i 'SMS_TEST_MODE\|APP_DEBUG' /var/www/html/.env

echo ""
echo "=== checkSMSCode function ==="
docker compose exec -T php grep -A 10 'function checkSMSCode' /var/www/html/app/Common/functions.php

echo ""
echo "=== config cache check ==="
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo 'SMS_TEST_MODE env()=' . var_export(env('SMS_TEST_MODE'), true) . PHP_EOL;
echo 'SMS_TEST_MODE config check=' . var_export(env('SMS_TEST_MODE', false), true) . PHP_EOL;
echo 'APP_DEBUG=' . var_export(env('APP_DEBUG'), true) . PHP_EOL;
"
