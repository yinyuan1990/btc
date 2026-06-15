#!/bin/bash
cd /www/otc/ZNHyue
docker compose exec -T php bash -c "echo '' > /var/www/html/storage/logs/laravel.log"
sleep 1
curl -s -X POST http://localhost:8000/api/escrow/user-payment/add \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOlwvXC8xMTEuMTcwLjM0LjgwOjgwMDBcL2FwaVwvdXNlclwvcmVnaXN0ZXIiLCJpYXQiOjE3NzY1MDk2MzEsImV4cCI6MTc3NzExNDQzMSwibmJmIjoxNzc2NTA5NjMxLCJqdGkiOiJJWkZVYnVyRkt4OFI0S3pDIiwic3ViIjo0NywicHJ2IjoiMjNiZDVjODk0OWY2MDBhZGIzOWU3MDFjNDAwODcyZGI3YTU5NzZmNyIsImxvZ2luX2NvZGUiOiJBMjhQN2MifQ.K2ve6kMMJZivJrq2ampIQgmkfGgzSQQVoQrHokif14Y" \
  -d '{"pay_type":"alipay","card_no":"13222222222"}'

echo ""
echo "=== 日志 ==="
docker compose exec -T php cat /var/www/html/storage/logs/laravel.log | grep -v 'max-time' | grep -v 'DingoRoute' | head -20
