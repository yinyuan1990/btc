#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project

echo "=== Check if config cache was recreated ==="
docker compose exec -T php ls -la /var/www/html/bootstrap/cache/config.php 2>&1

echo ""
echo "=== Check env in running PHP process ==="
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo 'SMS_TEST_MODE=' . var_export(env('SMS_TEST_MODE'), true) . PHP_EOL;
echo 'config_cached=' . var_export(file_exists('/var/www/html/bootstrap/cache/config.php'), true) . PHP_EOL;
"

echo ""
echo "=== Full checkSMSCode function ==="
docker compose exec -T php grep -n -A 25 'function checkSMSCode' /var/www/html/app/Common/functions.php

echo ""
echo "=== Check if there is another checkSMSCode definition ==="
docker compose exec -T php grep -rn 'function checkSMSCode' /var/www/html/app/
