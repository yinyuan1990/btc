#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 1. 完整路由列表中搜索 escrow ==="
docker compose exec -T php php artisan route:list 2>/dev/null | grep -i "escrow.*merchant" || echo "no escrow merchant routes found"

echo ""
echo "=== 2. 直接在容器内 curl 测试 ==="
docker compose exec -T php curl -s -X POST http://localhost/api/escrow/merchant/apply \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"real_name":"test","id_card":"410822199811012103","wallet_address":"TT25CAz5FZqwA5sVotd36hLUGv8j9FovHk","deposit_amount":"1000","deposit_tx_hash":"db1c30cb6c43cc23b764fe6dfbbac191458b87b557ab9e20832558a1b2d9bf6f","id_card_front":"http://example.com/a.jpg","id_card_back":"http://example.com/b.jpg","id_card_hand":"http://example.com/c.jpg"}' 2>/dev/null | head -200

echo ""
echo "=== 3. 查看日志 ==="
docker compose exec -T php bash -c "echo '' > /var/www/html/storage/logs/laravel.log"
sleep 1
docker compose exec -T php curl -s -X POST http://localhost/api/escrow/merchant/apply \
  -H "Content-Type: application/json" \
  -H "Accept: application/json" \
  -d '{"real_name":"test","id_card":"410822199811012103","wallet_address":"TT25CAz5FZqwA5sVotd36hLUGv8j9FovHk","deposit_amount":"1000","deposit_tx_hash":"db1c30cb6c43cc23b764fe6dfbbac191458b87b557ab9e20832558a1b2d9bf6f","id_card_front":"http://example.com/a.jpg","id_card_back":"http://example.com/b.jpg","id_card_hand":"http://example.com/c.jpg"}' 2>/dev/null | head -200
echo ""
echo "=== 日志内容 ==="
docker compose exec -T php cat /var/www/html/storage/logs/laravel.log | tail -50
