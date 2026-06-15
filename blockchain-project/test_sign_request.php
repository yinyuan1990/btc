<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ForexPlatform;

$platform = ForexPlatform::where('status', 1)->first();
echo "AppID: {$platform->appid}\n";
echo "Secret: {$platform->secret}\n\n";

$timestamp = (string)time();
$params = [
    'forex_order_id' => 'FX_TEST_' . time(),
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
$str = implode('&', $pairs) . $platform->secret . $timestamp;
$sign = md5($str);
$params['sign'] = $sign;

echo "Sign string: {$str}\n";
echo "Sign: {$sign}\n\n";

// curl to self
$url = 'http://otc-nginx:80/api/forex/order/buy';
echo "Testing URL: {$url}\n";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Accept: application/json',
]);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$resp = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: {$httpCode}\n";
if ($error) echo "Curl Error: {$error}\n";
echo "Response: {$resp}\n\n";

// Also test with URL params (GET-style sign)
echo "=== Also testing with /api/forex/rate via GET ===\n";
$rateParams = [
    'appid' => $platform->appid,
    'timestamp' => $timestamp,
];
$sorted2 = array_keys($rateParams);
sort($sorted2);
$pairs2 = [];
foreach ($sorted2 as $k) {
    $pairs2[] = rawurlencode($k) . '=' . rawurlencode($rateParams[$k]);
}
$str2 = implode('&', $pairs2) . $platform->secret . $timestamp;
$sign2 = md5($str2);
$rateParams['sign'] = $sign2;

$qs = http_build_query($rateParams);
$rateUrl = "http://otc-nginx:80/api/forex/rate?{$qs}";
echo "URL: {$rateUrl}\n";

$ch2 = curl_init($rateUrl);
curl_setopt($ch2, CURLOPT_HTTPHEADER, ['Accept: application/json']);
curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch2, CURLOPT_TIMEOUT, 10);
$resp2 = curl_exec($ch2);
$httpCode2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
curl_close($ch2);

echo "HTTP Code: {$httpCode2}\n";
echo "Response: {$resp2}\n";
