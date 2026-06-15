<?php
require __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;

$order = EscrowOrder::find(59);
if (!$order) {
    echo "Order 59 not found\n";
    exit;
}

echo "Order #59:\n";
echo "  status: {$order->status}\n";
echo "  order_type: {$order->order_type}\n";
echo "  merchant_id: {$order->merchant_id}\n";
echo "  usdt_amount: {$order->usdt_amount}\n";
echo "  source: {$order->source}\n";
echo "  forex_wallet: {$order->forex_wallet}\n";

try {
    $service = app(\App\Services\Escrow\EscrowOrderService::class);
    echo "\nCalling releaseOrder(59)...\n";
    $result = $service->releaseOrder(59);
    echo "Result: " . ($result ? 'true' : 'false') . "\n";
} catch (\Throwable $e) {
    echo "\nERROR: " . $e->getMessage() . "\n";
    echo "File: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "Trace:\n" . $e->getTraceAsString() . "\n";
}
