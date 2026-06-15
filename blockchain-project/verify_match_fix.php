<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;

$testAmounts = [10, 50, 100, 500, 700, 1000, 1500];

echo "=== 验证 min_amount/max_amount 限额检查 ===\n\n";

echo "当前活跃卖U挂单:\n";
$listings = MerchantListing::where('type', 2)->where('status', 1)->get();
foreach ($listings as $l) {
    echo "  ID={$l->id} price={$l->price} min_cny={$l->min_amount} max_cny={$l->max_amount} available={$l->available_amount}\n";
}
echo "\n";

foreach ($testAmounts as $usdt) {
    $matched = MerchantListing::query()
        ->where('type', MerchantListing::TYPE_SELL)
        ->where('status', 1)
        ->where('available_amount', '>=', $usdt)
        ->whereRaw('? * price >= min_amount', [$usdt])
        ->whereRaw('? * price <= max_amount', [$usdt])
        ->whereHas('merchant', function ($q) use ($usdt) {
            $q->where('status', OtcMerchant::STATUS_ACTIVE)
              ->where('global_switch_status', 1)
              ->whereNotNull('deposit_tx_hash')
              ->where('deposit_tx_hash', '!=', '')
              ->where('deposit_amount', '>=', $usdt);
        })
        ->get();

    $cnyRange = $matched->map(function ($m) use ($usdt) {
        return bcmul($usdt, $m->price, 2);
    });

    $status = $matched->count() > 0 ? 'MATCHED' : 'NO MATCH';
    $cnyStr = $cnyRange->isNotEmpty() ? " (CNY=" . $cnyRange->first() . ")" : '';
    echo "{$usdt} USDT => {$status} ({$matched->count()} listings){$cnyStr}";

    if ($matched->count() > 0) {
        foreach ($matched as $m) {
            $cny = bcmul($usdt, $m->price, 2);
            echo " | listing#{$m->id} min={$m->min_amount} max={$m->max_amount} cny={$cny}";
            $inRange = (bccomp($cny, $m->min_amount, 2) >= 0 && bccomp($cny, $m->max_amount, 2) <= 0);
            echo $inRange ? ' [OK]' : ' [BUG!]';
        }
    }
    echo "\n";
}

echo "\n=== 边界验证 ===\n";
$listing = $listings->first();
if ($listing) {
    $minUsdt = bcdiv($listing->min_amount, $listing->price, 6);
    $maxUsdt = bcdiv($listing->max_amount, $listing->price, 6);
    echo "挂单#{$listing->id} price={$listing->price} => USDT范围约 [{$minUsdt}, {$maxUsdt}]\n";
    echo "  min边界: {$minUsdt} USDT * {$listing->price} = " . bcmul($minUsdt, $listing->price, 2) . " CNY (需 >= {$listing->min_amount})\n";
    echo "  max边界: {$maxUsdt} USDT * {$listing->price} = " . bcmul($maxUsdt, $listing->price, 2) . " CNY (需 <= {$listing->max_amount})\n";
}
