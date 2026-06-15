<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ForexPlatform;

$platform = ForexPlatform::where('status', 1)->first();
$timestamp = (string)time();
$params = [
    'forex_order_id' => 'FX_PAYTEST_' . time(),
    'usdt_amount' => '100',
    'pay_method' => 'bank',
    'appid' => $platform->appid,
    'timestamp' => $timestamp,
];
$sorted = array_keys($params);
sort($sorted);
$pairs = [];
foreach ($sorted as $k) {
    $pairs[] = rawurlencode($k) . '=' . rawurlencode($params[$k]);
}
$sign = md5(implode('&', $pairs) . $platform->secret . $timestamp);
$params['sign'] = $sign;

$ch = curl_init('http://otc-nginx:80/api/forex/order/buy');
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'Accept: application/json']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
$resp = curl_exec($ch);
curl_close($ch);

$data = json_decode($resp, true);
echo "Response code: " . ($data['code'] ?? 'null') . "\n";

if ($data['code'] === 0) {
    echo "Order: {$data['data']['order_no']}\n";
    echo "Payment methods count: " . count($data['data']['payment_methods'] ?? []) . "\n";
    foreach (($data['data']['payment_methods'] ?? []) as $pm) {
        echo "  type={$pm['type']} name={$pm['account_name']} no={$pm['account_no']} bank={$pm['bank_name']}\n";
    }
} else {
    echo "Error: {$data['message']}\n";
}
