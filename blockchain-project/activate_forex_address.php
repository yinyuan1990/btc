<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

$targetAddress = 'TRVNuid42hJB9Y1X3WqjjgLcQF3tWVeqVe';
$platformAddress = config('blockchain.tron.platform_address');
$apiUrl = config('blockchain.tron.api_url', 'https://api.shasta.trongrid.io');

echo "=== 激活外汇池地址 ===\n";
echo "Target: {$targetAddress}\n";
echo "From: {$platformAddress}\n\n";

// 从平台钱包发送 10 TRX 到外汇池地址来激活它
$amount = 10000000; // 10 TRX in sun

$tronService = \App\Services\Blockchain\BlockchainServiceFactory::create();

// 先检查平台钱包 TRX 余额
echo "平台钱包 TRX 余额: ";
$ch = curl_init($apiUrl . '/wallet/getaccount');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['address' => $platformAddress, 'visible' => true]));
$resp = curl_exec($ch);
curl_close($ch);
$acct = json_decode($resp, true);
$trxBalance = ($acct['balance'] ?? 0) / 1000000;
echo "{$trxBalance} TRX\n";

if ($trxBalance < 10) {
    echo "TRX 不足，无法激活\n";
    exit;
}

// 创建 TRX 转账交易
echo "发送 10 TRX...\n";
$ch = curl_init($apiUrl . '/wallet/createtransaction');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'owner_address' => $platformAddress,
    'to_address' => $targetAddress,
    'amount' => $amount,
    'visible' => true,
]));
$resp = curl_exec($ch);
curl_close($ch);
$tx = json_decode($resp, true);

if (!isset($tx['txID'])) {
    echo "创建交易失败: " . json_encode($tx) . "\n";
    exit;
}

echo "TX ID: {$tx['txID']}\n";

// 签名（TRON格式：v = 27 + recoveryParam）
$privateKey = str_replace('0x', '', config('blockchain.tron.platform_private_key'));
$ec = new \Elliptic\EC('secp256k1');
$key = $ec->keyFromPrivate($privateKey, 'hex');
$signature = $key->sign($tx['txID'], ['canonical' => true]);
$r = str_pad($signature->r->toString(16), 64, '0', STR_PAD_LEFT);
$s = str_pad($signature->s->toString(16), 64, '0', STR_PAD_LEFT);
$v = str_pad(dechex(27 + $signature->recoveryParam), 2, '0', STR_PAD_LEFT);
$sig = $r . $s . $v;

$tx['signature'] = [$sig];

// 广播
$ch = curl_init($apiUrl . '/wallet/broadcasttransaction');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($tx));
$resp = curl_exec($ch);
curl_close($ch);
$result = json_decode($resp, true);

echo "Broadcast: " . json_encode($result) . "\n";

if (isset($result['result']) && $result['result'] === true) {
    echo "\n等待确认...\n";
    sleep(5);
    
    // 检查目标账户余额
    $ch = curl_init($apiUrl . '/wallet/getaccount');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['address' => $targetAddress, 'visible' => true]));
    $resp = curl_exec($ch);
    curl_close($ch);
    $acct = json_decode($resp, true);
    $trx = ($acct['balance'] ?? 0) / 1000000;
    echo "{$targetAddress} TRX = {$trx}\n";
    echo "账户已激活: " . (isset($acct['create_time']) ? 'YES' : 'NO') . "\n";
} else {
    echo "广播失败\n";
}
