<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$txHash = '371ef9736e90d73cf1318719e311bed68e934f86c78752b12d9275ee13385425';
echo "=== 查询 release TX ===\n";
echo "TX: https://nile.tronscan.org/#/transaction/{$txHash}\n\n";

// 查交易详情
$url = "https://api.shasta.trongrid.io/wallet/gettransactioninfobyid";
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['value' => $txHash]));
$resp = curl_exec($ch);
curl_close($ch);
$txInfo = json_decode($resp, true);
echo "Receipt result: " . ($txInfo['receipt']['result'] ?? 'N/A') . "\n";
echo "Energy used: " . ($txInfo['receipt']['energy_usage_total'] ?? 'N/A') . "\n";

if (isset($txInfo['log'])) {
    echo "Events count: " . count($txInfo['log']) . "\n";
    foreach ($txInfo['log'] as $i => $log) {
        echo "  Event[$i] topics: " . json_encode($log['topics'] ?? []) . "\n";
        echo "  Event[$i] data: " . ($log['data'] ?? '') . "\n";
    }
}

if (isset($txInfo['contractResult'])) {
    foreach ($txInfo['contractResult'] as $i => $r) {
        echo "contractResult[$i]: " . substr($r, 0, 200) . "\n";
    }
}

echo "\n=== hy.txt 最后30行 ===\n";
$logFile = '/var/www/html/hy.txt';
if (file_exists($logFile)) {
    $lines = file($logFile);
    $total = count($lines);
    $start = max(0, $total - 30);
    for ($i = $start; $i < $total; $i++) {
        echo $lines[$i];
    }
} else {
    echo "hy.txt 不存在\n";
}

echo "\n\n=== 再次检查余额 ===\n";
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
$addrs = [
    'TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe' => 'forex_wallet (tron_address)',
    'TERie52w4J8xQcDda3Y75D7eAttxZxaHj8' => 'wallet_address',
];
foreach ($addrs as $addr => $label) {
    try {
        $usdt = $blockchain->getUsdtBalance($addr);
        echo "{$label} ({$addr}): USDT={$usdt}\n";
    } catch (\Exception $e) {
        echo "{$label}: error - {$e->getMessage()}\n";
    }
}
