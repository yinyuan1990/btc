#!/bin/bash
cd /www/otc/ZNHyue/blockchain-project

echo "=== Check if config is cached ==="
docker compose exec -T php ls -la /var/www/html/bootstrap/cache/config.php 2>&1

echo ""
echo "=== Remove config cache ==="
docker compose exec -T php rm -f /var/www/html/bootstrap/cache/config.php
docker compose exec -T php php artisan config:clear

echo ""
echo "=== Verify env() now works ==="
docker compose exec -T php php -r "
require_once '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo 'SMS_TEST_MODE=' . var_export(env('SMS_TEST_MODE'), true) . PHP_EOL;
echo 'SMS_TEST_MODE(default false)=' . var_export(env('SMS_TEST_MODE', false), true) . PHP_EOL;
"
