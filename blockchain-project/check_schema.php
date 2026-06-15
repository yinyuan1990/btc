<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "=== otc_merchants columns ===\n";
$cols = DB::select('SHOW COLUMNS FROM otc_merchants');
foreach ($cols as $c) {
    echo "{$c->Field} | {$c->Type} | default={$c->Default}\n";
}

echo "\n=== forex_platforms columns ===\n";
$cols = DB::select('SHOW COLUMNS FROM forex_platforms');
foreach ($cols as $c) {
    echo "{$c->Field} | {$c->Type} | default={$c->Default}\n";
}

echo "\n=== merchant_listings columns ===\n";
$cols = DB::select('SHOW COLUMNS FROM merchant_listings');
foreach ($cols as $c) {
    echo "{$c->Field} | {$c->Type} | default={$c->Default}\n";
}

echo "\n=== escrow_orders columns ===\n";
$cols = DB::select('SHOW COLUMNS FROM escrow_orders');
foreach ($cols as $c) {
    echo "{$c->Field} | {$c->Type} | default={$c->Default}\n";
}
