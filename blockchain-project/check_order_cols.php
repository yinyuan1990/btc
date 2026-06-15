<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

$cols = DB::select("SHOW COLUMNS FROM escrow_orders WHERE Field IN ('actual_amount', 'fee', 'forex_wallet', 'chain_tx_hash')");
foreach ($cols as $c) {
    echo $c->Field . ' => ' . $c->Type . PHP_EOL;
}
