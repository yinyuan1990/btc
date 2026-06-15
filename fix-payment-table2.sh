#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 修改前表结构 ==="
docker compose exec -T mysql mysql -u root -proot otc_db -e "DESCRIBE user_payments;"

echo ""
echo "=== 执行 ALTER TABLE ==="
docker compose exec -T mysql mysql -u root -proot otc_db -e "
ALTER TABLE user_payments 
  CHANGE COLUMN \`type\` \`pay_type\` VARCHAR(20) NOT NULL DEFAULT '',
  CHANGE COLUMN \`account\` \`card_no\` VARCHAR(255) DEFAULT NULL,
  CHANGE COLUMN \`name\` \`real_name\` VARCHAR(255) DEFAULT NULL,
  CHANGE COLUMN \`bank_address\` \`open_bank\` VARCHAR(255) DEFAULT NULL,
  CHANGE COLUMN \`qrcode\` \`code_img\` VARCHAR(255) DEFAULT NULL;
"

echo ""
echo "=== 修改后表结构 ==="
docker compose exec -T mysql mysql -u root -proot otc_db -e "DESCRIBE user_payments;"
