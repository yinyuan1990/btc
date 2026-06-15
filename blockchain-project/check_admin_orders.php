<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;

$orders = EscrowOrder::with(['member:user_id,username,phone', 'merchant.user:user_id,username,phone'])
    ->orderByDesc('created_at')
    ->paginate(20);

echo "Total: {$orders->total()}\n\n";
foreach ($orders->items() as $o) {
    $memberName = $o->member ? ($o->member->username ?? $o->member->phone ?? '-') : '(no member)';
    $merchantName = ($o->merchant && $o->merchant->user) ? ($o->merchant->user->username ?? '-') : '(no merchant)';
    echo "ID={$o->id} | {$o->order_no} | type={$o->order_type} | status={$o->status} | source={$o->source} | member={$memberName}(id={$o->member_id}) | merchant={$merchantName}\n";
}
