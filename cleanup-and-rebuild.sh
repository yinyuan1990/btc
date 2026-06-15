#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 清理测试数据 (curl测试的id 5) ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "DELETE FROM user_payments WHERE id = 5; SELECT * FROM user_payments;"

echo ""
echo "=== 清理 PHP 缓存 ==="
docker compose exec -T php php artisan config:clear 2>/dev/null
docker compose exec -T php php artisan cache:clear 2>/dev/null
echo "缓存已清理"
