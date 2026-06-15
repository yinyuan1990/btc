#!/bin/bash
cd /www/otc/ZNHyue

echo "=== Fix escrow_orders schema ==="

docker compose exec -T php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "--- Current escrow_orders columns ---\n";
$cols = DB::select("SHOW COLUMNS FROM escrow_orders");
foreach ($cols as $c) {
    echo "  {$c->Field} ({$c->Type}) null={$c->Null} default={$c->Default}\n";
}

echo "\n--- Adding missing columns ---\n";

$needed = [
    "timeout_at" => "ALTER TABLE escrow_orders ADD COLUMN timeout_at TIMESTAMP NULL DEFAULT NULL AFTER locked_at",
    "pay_type" => "ALTER TABLE escrow_orders ADD COLUMN pay_type VARCHAR(32) NULL DEFAULT NULL AFTER price",
];

foreach ($needed as $col => $sql) {
    $exists = DB::select("SHOW COLUMNS FROM escrow_orders LIKE ?", [$col]);
    if (count($exists) > 0) {
        echo "  {$col}: already exists\n";
    } else {
        try {
            DB::statement($sql);
            echo "  {$col}: ADDED\n";
        } catch (Exception $e) {
            echo "  {$col}: ERROR - " . $e->getMessage() . "\n";
        }
    }
}

echo "\n--- Updated columns ---\n";
$cols = DB::select("SHOW COLUMNS FROM escrow_orders");
foreach ($cols as $c) {
    echo "  {$c->Field} ({$c->Type})\n";
}
'

echo ""
echo "=== Done ==="
