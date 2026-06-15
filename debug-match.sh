#!/bin/bash
echo "=== Debug matching ==="
docker exec otc-php php -r '
require "/var/www/html/vendor/autoload.php";
$app = require_once "/var/www/html/bootstrap/app.php";
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($req = Illuminate\Http\Request::create("/", "GET"));

use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;

echo "TYPE_BUY=" . MerchantListing::TYPE_BUY . " TYPE_SELL=" . MerchantListing::TYPE_SELL . PHP_EOL;
echo "STATUS_ACTIVE=" . OtcMerchant::STATUS_ACTIVE . PHP_EOL;

// Check listing #19
$l = MerchantListing::find(19);
echo PHP_EOL . "Listing #19:" . PHP_EOL;
echo "  type=" . $l->type . " (need TYPE_SELL=" . MerchantListing::TYPE_SELL . ")" . PHP_EOL;
echo "  status=" . $l->status . PHP_EOL;
echo "  payment=" . $l->payment_method . PHP_EOL;
echo "  available=" . $l->available_amount . PHP_EOL;
echo "  min=" . $l->min_amount . " max=" . $l->max_amount . PHP_EOL;

// Check merchant #8
$m = OtcMerchant::find($l->merchant_id);
echo PHP_EOL . "Merchant #" . $m->id . ":" . PHP_EOL;
echo "  user_id=" . $m->user_id . PHP_EOL;
echo "  status=" . $m->status . " (need ACTIVE=" . OtcMerchant::STATUS_ACTIVE . ")" . PHP_EOL;
echo "  global_switch=" . $m->global_switch_status . PHP_EOL;
echo "  deposit_tx_hash=" . ($m->deposit_tx_hash ?? "NULL") . PHP_EOL;
echo "  deposit_amount=" . $m->deposit_amount . PHP_EOL;

// Check query
echo PHP_EOL . "--- Run exact matching query ---" . PHP_EOL;
$memberId = 47;
$usdtAmount = "100";
$cnyAmount = "700";

$q = MerchantListing::query()
    ->where("type", MerchantListing::TYPE_SELL)
    ->where("status", 1)
    ->where("min_amount", "<=", $cnyAmount)
    ->where("max_amount", ">=", $cnyAmount)
    ->where("available_amount", ">=", $usdtAmount)
    ->whereHas("merchant", function ($q) use ($memberId, $usdtAmount) {
        $q->where("status", OtcMerchant::STATUS_ACTIVE)
          ->where("global_switch_status", 1)
          ->whereNotNull("deposit_tx_hash")
          ->where("deposit_tx_hash", "!=", "")
          ->where("deposit_amount", ">=", $usdtAmount)
          ->where("user_id", "!=", $memberId);
    })
    ->where("payment_method", "bank");

echo "SQL: " . $q->toSql() . PHP_EOL;
$results = $q->get();
echo "Results: " . $results->count() . PHP_EOL;
foreach ($results as $r) {
    echo "  -> Listing #" . $r->id . " merchant=" . $r->merchant_id . PHP_EOL;
}
'
