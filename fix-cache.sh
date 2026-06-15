#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Clear all cache ==="
docker compose exec -T php php artisan config:clear
docker compose exec -T php php artisan cache:clear
docker compose exec -T php php artisan config:cache

echo ""
echo "=== Verify config values ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
echo 'escrow_address: ' . config('blockchain.tron.escrow_address') . PHP_EOL;
echo 'platform_address: ' . config('blockchain.tron.platform_address') . PHP_EOL;
echo 'escrow_contract: ' . config('blockchain.escrow_contract') . PHP_EOL;
echo 'platform_wallet: ' . config('blockchain.platform_wallet') . PHP_EOL;
"

echo ""
echo "=== Test API ==="
TOKEN="eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOlwvXC8xMTEuMTcwLjM0LjgwOjgwMDBcL2FkbWluLWFwaVwvbG9naW4iLCJpYXQiOjE3NzY0MzU4NzUsImV4cCI6MTc3NzA0MDY3NSwibmJmIjoxNzc2NDM1ODc1LCJqdGkiOiJ5QVdFMGVucDhNSENtZk5NIiwic3ViIjoxLCJwcnYiOiJkZjg4M2RiOTdiZDA1ZWY4ZmY4NTA4MmQ2ODZjNDVlODMyZTU5M2E5In0.dVX8XL23RSYauBAEqIVMLXoOO1pIahnuQG1ZC9uTeKM"
curl -s http://127.0.0.1:8000/admin-api/admin/contract-config/overview \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $TOKEN"
echo ""
