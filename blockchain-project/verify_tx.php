<?php
$txHash = '872324f009f1cfa05dd03d56f04a169bdfcbb6c68893e1b974c8983bc2d3138c';
$apiUrl = 'https://api.shasta.trongrid.io';

echo "TX: https://shasta.tronscan.org/#/transaction/{$txHash}\n\n";

$ch = curl_init($apiUrl . '/wallet/gettransactioninfobyid');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['value' => $txHash]));
$resp = curl_exec($ch);
curl_close($ch);
$info = json_decode($resp, true);

echo "Receipt result: " . ($info['receipt']['result'] ?? 'N/A') . "\n";
echo "Energy: " . ($info['receipt']['energy_usage_total'] ?? 'N/A') . "\n";

if (isset($info['log'])) {
    echo "Events: " . count($info['log']) . "\n";
    foreach ($info['log'] as $i => $log) {
        echo "  [$i] data: " . ($log['data'] ?? '') . "\n";
    }
}

if (isset($info['contractResult'])) {
    foreach ($info['contractResult'] as $r) {
        if (strlen($r) > 8) {
            echo "contractResult: " . substr($r, 0, 200) . "\n";
            // decode revert message
            $msgHex = substr($r, 8 + 64 + 64);
            $len = hexdec(substr($r, 8 + 64, 64));
            $msg = hex2bin(substr($msgHex, 0, $len * 2));
            echo "Revert message: {$msg}\n";
        } else {
            echo "contractResult: {$r}\n";
        }
    }
}

// 检查余额
echo "\n=== 余额 ===\n";
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
echo "TERie52w4J8xQcDda3Y75D7eAttxZxaHj8: USDT=" . $blockchain->getUsdtBalance('TERie52w4J8xQcDda3Y75D7eAttxZxaHj8') . "\n";
echo "平台钱包: USDT=" . $blockchain->getUsdtBalance(config('blockchain.tron.platform_address')) . "\n";
