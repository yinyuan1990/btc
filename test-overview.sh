#!/bin/bash
cd /www/otc/ZNHyue

# 清空hy.txt
> /www/otc/ZNHyue/hy.txt

# 用真实token测试
TOKEN="eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOlwvXC8xMTEuMTcwLjM0LjgwOjgwMDBcL2FkbWluLWFwaVwvbG9naW4iLCJpYXQiOjE3NzY0MzU4NzUsImV4cCI6MTc3NzA0MDY3NSwibmJmIjoxNzc2NDM1ODc1LCJqdGkiOiJ5QVdFMGVucDhNSENtZk5NIiwic3ViIjoxLCJwcnYiOiJkZjg4M2RiOTdiZDA1ZWY4ZmY4NTA4MmQ2ODZjNDVlODMyZTU5M2E5In0.dVX8XL23RSYauBAEqIVMLXoOO1pIahnuQG1ZC9uTeKM"

echo "=== Testing with token ==="
RESP=$(curl -s -w '\nHTTP_CODE:%{http_code}' \
  http://127.0.0.1:8000/admin-api/admin/contract-config/overview \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $TOKEN")
echo "$RESP"

echo ""
echo "=== hy.txt content ==="
cat /www/otc/ZNHyue/hy.txt 2>/dev/null || echo "(empty)"

echo ""
echo "=== Latest Laravel log errors ==="
grep -i 'ERROR\|Exception\|fatal' /www/otc/ZNHyue/blockchain-project/storage/logs/laravel.log 2>/dev/null | tail -10

echo ""
echo "=== Check controller file namespace ==="
head -8 /www/otc/ZNHyue/blockchain-project/app/Http/Controllers/Admin/ContractConfigController.php
