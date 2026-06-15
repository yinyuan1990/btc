#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 同步 user_identity：所有在 otc_merchants 中 status=1 的用户设为承兑商 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
UPDATE users u
INNER JOIN otc_merchants m ON u.user_id = m.user_id
SET u.user_identity = 2
WHERE m.status = 1 AND m.deleted_at IS NULL;
"

echo ""
echo "=== 验证结果 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT u.user_id, u.username, u.user_identity,
       m.id AS merchant_id, m.status AS merchant_status, m.real_name
FROM users u
LEFT JOIN otc_merchants m ON u.user_id = m.user_id AND m.deleted_at IS NULL
WHERE m.id IS NOT NULL
ORDER BY u.user_id;
"
