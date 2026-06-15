<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\ForexPlatform;

$platform = ForexPlatform::where('status', 1)->first();
if (!$platform) { die("No active platform\n"); }

echo "=== 平台信息 ===\n";
echo "ID: {$platform->id}\n";
echo "AppID: {$platform->appid}\n";
echo "Secret: {$platform->secret}\n";
echo "Secret length: " . strlen($platform->secret) . "\n";
echo "Secret hex: " . bin2hex($platform->secret) . "\n\n";

// 模拟前端发的参数
$timestamp = '1776581225';
$params = [
    'forex_order_id' => 'FX17765812259730L03',
    'usdt_amount' => '100',
    'pay_method' => 'bank',
    'appid' => $platform->appid,
    'timestamp' => $timestamp,
];

echo "=== 后端签名过程 ===\n";
$paramsNoSign = $params;
ksort($paramsNoSign);
echo "Sorted keys: " . implode(', ', array_keys($paramsNoSign)) . "\n";
$queryStr = http_build_query($paramsNoSign);
echo "http_build_query: {$queryStr}\n";
$fullStr = $queryStr . $platform->secret . $timestamp;
echo "Full string: {$fullStr}\n";
echo "MD5: " . md5($fullStr) . "\n\n";

// 模拟前端JS的签名方式 (encodeURIComponent)
echo "=== JS 前端签名过程(模拟) ===\n";
$sorted = array_keys($params);
sort($sorted);
$pairs = [];
foreach ($sorted as $k) {
    $pairs[] = rawurlencode($k) . '=' . rawurlencode($params[$k]);
}
$jsPairsStr = implode('&', $pairs);
echo "JS pairs: {$jsPairsStr}\n";
$jsFullStr = $jsPairsStr . $platform->secret . $timestamp;
echo "JS full string: {$jsFullStr}\n";
echo "JS MD5: " . md5($jsFullStr) . "\n\n";

// 对比
echo "=== 差异对比 ===\n";
echo "PHP http_build_query: {$queryStr}\n";
echo "JS  encodeURIComponent: {$jsPairsStr}\n";
echo "相同: " . ($queryStr === $jsPairsStr ? 'YES' : 'NO') . "\n";
if ($queryStr !== $jsPairsStr) {
    echo "\n差异在于:\n";
    echo "PHP 用 urlencode (空格 → +)\n";
    echo "JS  用 encodeURIComponent (空格 → %20)\n";
    for ($i = 0; $i < min(strlen($queryStr), strlen($jsPairsStr)); $i++) {
        if ($queryStr[$i] !== $jsPairsStr[$i]) {
            echo "位置 {$i}: PHP='{$queryStr[$i]}' JS='{$jsPairsStr[$i]}'\n";
        }
    }
}
