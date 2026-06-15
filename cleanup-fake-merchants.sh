#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 关闭无保证金转账记录的承兑商 (ID 1-5) ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
UPDATE otc_merchants 
SET global_switch_status = 0 
WHERE id IN (1,2,3,4,5) 
AND (deposit_tx_hash IS NULL OR deposit_tx_hash = '');
"

echo ""
echo "=== 停用这些承兑商的所有挂单 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
UPDATE merchant_listings 
SET status = 0 
WHERE merchant_id IN (1,2,3,4,5);
"

echo ""
echo "=== 验证：活跃挂单中不再有脏数据 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT l.id, l.merchant_id, l.type, l.status, l.payment_method,
       m.status AS m_status, m.global_switch_status, m.deposit_tx_hash
FROM merchant_listings l
JOIN otc_merchants m ON l.merchant_id = m.id
WHERE l.status = 1
ORDER BY l.merchant_id;
"

echo ""
echo "=== 当前承兑商状态总览 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT id, user_id, status, global_switch_status, deposit_amount, 
       CASE WHEN deposit_tx_hash IS NULL OR deposit_tx_hash = '' THEN 'NO' ELSE 'YES' END AS has_tx,
       real_name
FROM otc_merchants ORDER BY id;
"
