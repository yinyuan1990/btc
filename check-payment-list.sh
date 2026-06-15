#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 数据库中所有 user_payments 记录 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "SELECT * FROM user_payments;"

echo ""
echo "=== 测试 my-list 接口 ==="
docker compose exec -T php bash -c "echo '' > /var/www/html/storage/logs/laravel.log"
sleep 1
curl -s http://localhost:8000/api/escrow/user-payment/my-list \
  -H "Accept: application/json" \
  -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOlwvXC8xMTEuMTcwLjM0LjgwOjgwMDBcL2FwaVwvdXNlclwvcmVnaXN0ZXIiLCJpYXQiOjE3NzY1MDk2MzEsImV4cCI6MTc3NzExNDQzMSwibmJmIjoxNzc2NTA5NjMxLCJqdGkiOiJJWkZVYnVyRkt4OFI0S3pDIiwic3ViIjo0NywicHJ2IjoiMjNiZDVjODk0OWY2MDBhZGIzOWU3MDFjNDAwODcyZGI3YTU5NzZmNyIsImxvZ2luX2NvZGUiOiJBMjhQN2MifQ.K2ve6kMMJZivJrq2ampIQgmkfGgzSQQVoQrHokif14Y"

echo ""
echo ""
echo "=== 日志 ==="
docker compose exec -T php bash -c "cat /var/www/html/storage/logs/laravel.log | tail -10"
