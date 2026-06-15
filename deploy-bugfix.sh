#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 1. PHP config cache ==="
docker compose exec -T php php artisan config:cache

echo ""
echo "=== 2. Build web-frontend ==="
docker compose build web-frontend --no-cache

echo ""
echo "=== 3. Build admin-frontend ==="
docker compose build admin-frontend --no-cache

echo ""
echo "=== 4. Restart all frontends ==="
docker compose up -d --force-recreate web-frontend admin-frontend

echo ""
echo "=== Done ==="
