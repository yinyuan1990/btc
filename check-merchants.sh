#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 所有承兑商 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT id, user_id, status, global_switch_status, deposit_amount, deposit_tx_hash, wallet_address, real_name, created_at 
FROM otc_merchants ORDER BY id;
"

echo ""
echo "=== 活跃挂单 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT l.id, l.merchant_id, l.type, l.status, l.payment_method, l.price, l.min_amount, l.max_amount, l.available_amount,
       m.status AS merchant_status, m.global_switch_status, m.deposit_amount
FROM merchant_listings l
LEFT JOIN otc_merchants m ON l.merchant_id = m.id
WHERE l.status = 1
ORDER BY l.merchant_id;
"

echo ""
echo "=== 无保证金或未走转账流程的承兑商 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT id, user_id, status, deposit_amount, deposit_tx_hash, real_name
FROM otc_merchants 
WHERE (deposit_amount = 0 OR deposit_amount IS NULL OR deposit_tx_hash IS NULL OR deposit_tx_hash = '')
AND status = 1;
"

echo ""
echo "=== 冻结的承兑商仍有活跃挂单 ==="
docker compose exec -T mysql mysql -u root -proot blockchain -e "
SELECT m.id AS merchant_id, m.status AS merchant_status, m.real_name, l.id AS listing_id, l.status AS listing_status
FROM otc_merchants m
JOIN merchant_listings l ON l.merchant_id = m.id AND l.status = 1
WHERE m.status != 1;
"
