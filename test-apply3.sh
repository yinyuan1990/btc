#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 1. 从nginx容器内curl(或直接从宿主机) ==="
curl -s -X POST http://localhost:8000/api/escrow/merchant/apply \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"real_name":"test","id_card":"410822199811012103","wallet_address":"TT25CAz5FZqwA5sVotd36hLUGv8j9FovHk","deposit_amount":"1000","deposit_tx_hash":"db1c30cb6c43cc23b764fe6dfbbac191458b87b557ab9e20832558a1b2d9bf6f","id_card_front":"http://example.com/a.jpg","id_card_back":"http://example.com/b.jpg","id_card_hand":"http://example.com/c.jpg"}' 2>/dev/null

echo ""
echo "=== 2. 清日志后再次请求 ==="
docker compose exec -T php bash -c "echo '' > /var/www/html/storage/logs/laravel.log"
sleep 1
curl -s -X POST http://localhost:8000/api/escrow/merchant/apply \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"real_name":"test","id_card":"410822199811012103","wallet_address":"TT25CAz5FZqwA5sVotd36hLUGv8j9FovHk","deposit_amount":"1000","deposit_tx_hash":"db1c30cb6c43cc23b764fe6dfbbac191458b87b557ab9e20832558a1b2d9bf6f","id_card_front":"http://example.com/a.jpg","id_card_back":"http://example.com/b.jpg","id_card_hand":"http://example.com/c.jpg"}' 2>/dev/null

echo ""
echo "=== 3. 查看日志 ==="
docker compose exec -T php cat /var/www/html/storage/logs/laravel.log | grep -v 'max-time' | tail -40

echo ""
echo "=== 4. 检查 Dingo 路由 ==="
docker compose exec -T php php artisan api:routes 2>/dev/null | grep -i "merchant.*apply" || echo "no dingo merchant apply routes"
