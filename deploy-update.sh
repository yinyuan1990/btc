#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 1. Clear PHP config cache ==="
docker compose exec -T php php artisan config:cache

echo ""
echo "=== 2. Rebuild admin-frontend ==="
docker compose build admin-frontend --no-cache

echo ""
echo "=== 3. Restart admin-frontend ==="
docker compose up -d --force-recreate admin-frontend

echo ""
echo "=== 4. Test API ==="
sleep 3
curl -s http://127.0.0.1:8000/admin-api/admin/contract-config/overview \
  -H 'Accept: application/json' \
  -H 'Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOlwvXC8xMTEuMTcwLjM0LjgwOjgwMDBcL2FkbWluLWFwaVwvbG9naW4iLCJpYXQiOjE3NzY0MzU4NzUsImV4cCI6MTc3NzA0MDY3NSwibmJmIjoxNzc2NDM1ODc1LCJqdGkiOiJ5QVdFMGVucDhNSENtZk5NIiwic3ViIjoxLCJwcnYiOiJkZjg4M2RiOTdiZDA1ZWY4ZmY4NTA4MmQ2ODZjNDVlODMyZTU5M2E5In0.dVX8XL23RSYauBAEqIVMLXoOO1pIahnuQG1ZC9uTeKM' | python3 -m json.tool
echo ""
echo "=== Done ==="
