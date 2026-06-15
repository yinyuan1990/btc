<?php
$txHash = 'dacc654d8b67984336877e11b1c9abbcef8cb2e913fbd161ba06880d35e03108';
echo "TX: https://shasta.tronscan.org/#/transaction/{$txHash}\n\n";

$url = "https://api.shasta.trongrid.io/wallet/gettransactioninfobyid";
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['value' => $txHash]));
$resp = curl_exec($ch);
curl_close($ch);
$info = json_decode($resp, true);

echo "Receipt result: " . ($info['receipt']['result'] ?? 'N/A') . "\n";
echo "Energy used: " . ($info['receipt']['energy_usage_total'] ?? 'N/A') . "\n";

if (isset($info['log'])) {
    echo "Events (" . count($info['log']) . "):\n";
    foreach ($info['log'] as $i => $log) {
        echo "  Event[$i]: " . json_encode($log) . "\n";
    }
}

if (isset($info['contractResult'])) {
    foreach ($info['contractResult'] as $i => $r) {
        $decoded = '';
        if (strlen($r) > 8) {
            $hex = substr($r, 8 + 64 + 64); // skip selector + offset + length
            $decoded = hex2bin(substr($hex, 0, strpos($hex, '0') !== false ? (int)(strlen($hex)/2)*2 : strlen($hex)));
            $decoded = preg_replace('/[^\x20-\x7E]/', '', $decoded);
        }
        echo "contractResult[$i]: {$r}\n";
        if ($decoded) echo "  decoded: {$decoded}\n";
    }
}

// 查原始交易
$url2 = "https://api.shasta.trongrid.io/wallet/gettransactionbyid";
$ch2 = curl_init($url2);
curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch2, CURLOPT_POST, true);
curl_setopt($ch2, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch2, CURLOPT_POSTFIELDS, json_encode(['value' => $txHash]));
$resp2 = curl_exec($ch2);
curl_close($ch2);
$tx = json_decode($resp2, true);

if (isset($tx['raw_data']['contract'][0]['parameter']['value'])) {
    $val = $tx['raw_data']['contract'][0]['parameter']['value'];
    echo "\nContract: " . ($val['contract_address'] ?? 'N/A') . "\n";
    echo "Data: " . ($val['data'] ?? 'N/A') . "\n";
    
    $data = $val['data'] ?? '';
    if (strlen($data) > 8) {
        $methodSig = substr($data, 0, 8);
        echo "Method: 0x{$methodSig}\n";
        
        // transfer(address,uint256) = a9059cbb
        if ($methodSig === 'a9059cbb') {
            $toHex = substr($data, 8, 64);
            $amountHex = substr($data, 72, 64);
            echo "To address (hex): {$toHex}\n";
            echo "Amount (hex): {$amountHex}\n";
            
            // Convert amount
            $amount = hexdec(ltrim($amountHex, '0'));
            echo "Amount: {$amount} sun = " . ($amount / 1000000) . " USDT\n";
        }
    }
}

echo "\n=== 余额 ===\n";
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
try {
    echo "TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe: USDT=" . $blockchain->getUsdtBalance('TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe') . "\n";
    echo "平台钱包: USDT=" . $blockchain->getUsdtBalance(config('blockchain.tron.platform_address')) . "\n";
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
