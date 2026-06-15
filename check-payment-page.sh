#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 查找 payment-methods 页面 ==="
docker compose exec -T web-frontend sh -c "find /app/.next -name '*.js' | xargs grep -l '添加失败\|payment-methods\|user-payment' 2>/dev/null | head -5"

echo ""
echo "=== 最新日志（检查用户最近请求）==="
docker compose exec -T php bash -c "tail -50 /var/www/html/storage/logs/laravel.log | grep -i 'error\|exception\|500' | tail -10"

echo ""
echo "=== 最新的 user_payments 记录 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "SELECT id, user_id, pay_type, card_no, created_at FROM user_payments ORDER BY id DESC LIMIT 10;"
