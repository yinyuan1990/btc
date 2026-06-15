#!/bin/bash
cd /www/otc/ZNHyue

echo "=== 修改前表结构 ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$cols = \DB::select('DESCRIBE user_payments');
foreach (\$cols as \$c) echo \$c->Field . ' (' . \$c->Type . ')' . PHP_EOL;
"

echo ""
echo "=== 执行 ALTER TABLE ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

\DB::statement(\"ALTER TABLE user_payments CHANGE \\\`type\\\` \\\`pay_type\\\` VARCHAR(20) NOT NULL DEFAULT ''\");
\DB::statement(\"ALTER TABLE user_payments CHANGE \\\`account\\\` \\\`card_no\\\` VARCHAR(255) DEFAULT NULL\");
\DB::statement(\"ALTER TABLE user_payments CHANGE \\\`name\\\` \\\`real_name\\\` VARCHAR(255) DEFAULT NULL\");
\DB::statement(\"ALTER TABLE user_payments CHANGE \\\`bank_address\\\` \\\`open_bank\\\` VARCHAR(255) DEFAULT NULL\");
\DB::statement(\"ALTER TABLE user_payments CHANGE \\\`qrcode\\\` \\\`code_img\\\` VARCHAR(255) DEFAULT NULL\");
echo 'ALTER TABLE 完成' . PHP_EOL;
"

echo ""
echo "=== 修改后表结构 ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
\$cols = \DB::select('DESCRIBE user_payments');
foreach (\$cols as \$c) echo \$c->Field . ' (' . \$c->Type . ')' . PHP_EOL;
"
