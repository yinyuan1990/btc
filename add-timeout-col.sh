#!/bin/bash
cd /www/otc/ZNHyue

docker compose exec -T php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    DB::statement("ALTER TABLE escrow_orders ADD COLUMN timeout_at TIMESTAMP NULL DEFAULT NULL AFTER locked_at");
    echo "timeout_at column added OK\n";
} catch (Exception $e) {
    if (strpos($e->getMessage(), "Duplicate column") !== false) {
        echo "timeout_at already exists\n";
    } else {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
}

// Also add admin_note if missing
try {
    DB::statement("ALTER TABLE escrow_orders ADD COLUMN admin_note TEXT NULL DEFAULT NULL AFTER arbitration_admin_id");
    echo "admin_note column added OK\n";
} catch (Exception $e) {
    if (strpos($e->getMessage(), "Duplicate column") !== false) {
        echo "admin_note already exists\n";
    } else {
        echo "ERROR: " . $e->getMessage() . "\n";
    }
}

// Verify
$cols = DB::select("SHOW COLUMNS FROM escrow_orders WHERE Field IN (\"timeout_at\", \"pay_type\", \"admin_note\")");
foreach ($cols as $c) {
    echo "VERIFIED: {$c->Field} ({$c->Type})\n";
}
'
