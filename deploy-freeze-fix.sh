#!/bin/bash
set -e
cd /www/otc/ZNHyue

echo "=== 1. 修复现存脏数据 ==="
docker compose exec -T php php -r "
require '/var/www/html/vendor/autoload.php';
\$app = require_once '/var/www/html/bootstrap/app.php';
\$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

// 冻结的承兑商(status=3)：关闭global_switch，停用所有挂单
\$frozen = DB::table('otc_merchants')->where('status', 3)->get();
foreach (\$frozen as \$m) {
    DB::table('otc_merchants')->where('id', \$m->id)->update(['global_switch_status' => 0]);
    \$affected = DB::table('merchant_listings')->where('merchant_id', \$m->id)->where('status', 1)->update(['status' => 0]);
    echo \"Merchant #{\$m->id} (frozen): global_switch->0, deactivated {\$affected} listings\" . PHP_EOL;
}

// 正常承兑商(status=1)且 global_switch=0 的（如审核通过后未开启的）：开启global_switch
\$needSwitch = DB::table('otc_merchants')->where('status', 1)->where('global_switch_status', 0)->get();
foreach (\$needSwitch as \$m) {
    DB::table('otc_merchants')->where('id', \$m->id)->update(['global_switch_status' => 1]);
    echo \"Merchant #{\$m->id} (active): global_switch->1\" . PHP_EOL;
}

echo '--- 修复后数据 ---' . PHP_EOL;
\$all = DB::table('otc_merchants')->select('id','status','global_switch_status')->get();
echo json_encode(\$all, JSON_PRETTY_PRINT) . PHP_EOL;
echo '--- 活跃挂单 ---' . PHP_EOL;
\$active = DB::table('merchant_listings')->where('status', 1)->select('id','merchant_id','type','status','available_amount')->get();
echo json_encode(\$active, JSON_PRETTY_PRINT) . PHP_EOL;
"

echo ""
echo "=== 2. 清除配置缓存 ==="
docker compose exec -T php php artisan config:clear
docker compose exec -T php php artisan cache:clear
docker compose exec -T php php artisan route:clear

echo ""
echo "=== 3. 重启 PHP 容器 ==="
docker compose restart php

echo ""
echo "=== 完成 ==="
