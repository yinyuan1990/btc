<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// otc_merchants: 承兑商独立费率
if (!Schema::hasColumn('otc_merchants', 'buy_fee_rate')) {
    DB::statement("ALTER TABLE otc_merchants ADD COLUMN buy_fee_rate decimal(6,3) DEFAULT NULL COMMENT '买入手续费率(%)，NULL=用全局'");
    echo "[OK] otc_merchants.buy_fee_rate added\n";
} else {
    echo "[SKIP] otc_merchants.buy_fee_rate exists\n";
}

if (!Schema::hasColumn('otc_merchants', 'sell_fee_rate')) {
    DB::statement("ALTER TABLE otc_merchants ADD COLUMN sell_fee_rate decimal(6,3) DEFAULT NULL COMMENT '卖出手续费率(%)，NULL=用全局'");
    echo "[OK] otc_merchants.sell_fee_rate added\n";
} else {
    echo "[SKIP] otc_merchants.sell_fee_rate exists\n";
}

// forex_platforms: 外汇平台独立费率
if (!Schema::hasColumn('forex_platforms', 'buy_fee_rate')) {
    DB::statement("ALTER TABLE forex_platforms ADD COLUMN buy_fee_rate decimal(6,3) DEFAULT NULL COMMENT '买入手续费率(%)，NULL=用全局'");
    echo "[OK] forex_platforms.buy_fee_rate added\n";
} else {
    echo "[SKIP] forex_platforms.buy_fee_rate exists\n";
}

if (!Schema::hasColumn('forex_platforms', 'sell_fee_rate')) {
    DB::statement("ALTER TABLE forex_platforms ADD COLUMN sell_fee_rate decimal(6,3) DEFAULT NULL COMMENT '卖出手续费率(%)，NULL=用全局'");
    echo "[OK] forex_platforms.sell_fee_rate added\n";
} else {
    echo "[SKIP] forex_platforms.sell_fee_rate exists\n";
}

echo "\nDone. Current fee columns:\n";

$merchants = DB::select("SELECT id, buy_fee_rate, sell_fee_rate FROM otc_merchants LIMIT 5");
echo "\notc_merchants sample:\n";
foreach ($merchants as $m) {
    echo "  id={$m->id} buy={$m->buy_fee_rate} sell={$m->sell_fee_rate}\n";
}

$platforms = DB::select("SELECT id, name, buy_fee_rate, sell_fee_rate FROM forex_platforms LIMIT 5");
echo "\nforex_platforms sample:\n";
foreach ($platforms as $p) {
    echo "  id={$p->id} name={$p->name} buy={$p->buy_fee_rate} sell={$p->sell_fee_rate}\n";
}
