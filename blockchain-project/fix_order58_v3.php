<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;
use App\Models\ForexPlatform;
use App\Services\Escrow\EscrowOrderService;

echo "=== 修复订单 #58 (v3) ===\n\n";

$order = EscrowOrder::find(58);
echo "当前状态: {$order->status}\n";
echo "order_type: {$order->order_type} (1=买U)\n";
echo "当前 forex_wallet: {$order->forex_wallet}\n";

$platform = ForexPlatform::find($order->forex_platform_id);
echo "平台 wallet_address (收款): {$platform->wallet_address}\n";
echo "平台 tron_address (外汇池): {$platform->tron_address}\n\n";

// 买U订单，forex_wallet 应该是 wallet_address
if ($order->order_type == EscrowOrder::TYPE_BUY) {
    $correctWallet = $platform->wallet_address;
    echo "买U订单 → USDT 应到外汇平台收款地址: {$correctWallet}\n";
} else {
    $correctWallet = $platform->tron_address ?: $platform->wallet_address;
    echo "卖U订单 → USDT 从外汇池地址: {$correctWallet}\n";
}

if ($order->forex_wallet !== $correctWallet) {
    echo "forex_wallet 不正确，修正中...\n";
    $order->forex_wallet = $correctWallet;
}

// 回退到 STATUS_PAID 以便重新释放
echo "\n步骤1: 回退状态到 STATUS_PAID(2)...\n";
$order->status = EscrowOrder::STATUS_PAID;
$order->completed_at = null;
$order->save();
echo "OK\n\n";

// 先确保 wallet_address 已激活（有 TRX）
echo "步骤2: 检查目标地址是否已激活...\n";
$apiUrl = config('blockchain.tron.api_url', 'https://api.shasta.trongrid.io');
$ch = curl_init($apiUrl . '/wallet/getaccount');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['address' => $correctWallet, 'visible' => true]));
$resp = curl_exec($ch);
curl_close($ch);
$acct = json_decode($resp, true);
$trxBalance = ($acct['balance'] ?? 0) / 1000000;
echo "{$correctWallet} TRX = {$trxBalance}\n";
$isActivated = isset($acct['create_time']);
echo "已激活: " . ($isActivated ? 'YES' : 'NO') . "\n\n";

if (!$isActivated) {
    echo "地址未激活，先发送 10 TRX...\n";
    $blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
    // 用 TronContractServiceV2 的签名逻辑
    $tronService = app(\App\Services\Blockchain\TronContractServiceV2::class);
    
    // 创建 TRX 转账
    $ch = curl_init($apiUrl . '/wallet/createtransaction');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
        'owner_address' => config('blockchain.tron.platform_address'),
        'to_address' => $correctWallet,
        'amount' => 10000000, // 10 TRX
        'visible' => true,
    ]));
    $resp = curl_exec($ch);
    curl_close($ch);
    $tx = json_decode($resp, true);
    
    if (!isset($tx['txID'])) {
        echo "创建交易失败: " . json_encode($tx) . "\n";
        exit(1);
    }
    
    // 用正确的 TRON 签名格式
    $pk = str_replace('0x', '', config('blockchain.tron.platform_private_key'));
    $ec = new \Elliptic\EC('secp256k1');
    $key = $ec->keyFromPrivate($pk, 'hex');
    $signature = $key->sign($tx['txID'], ['canonical' => true]);
    $r = str_pad($signature->r->toString(16), 64, '0', STR_PAD_LEFT);
    $s = str_pad($signature->s->toString(16), 64, '0', STR_PAD_LEFT);
    $v = str_pad(dechex(27 + $signature->recoveryParam), 2, '0', STR_PAD_LEFT);
    $tx['signature'] = [$r . $s . $v];
    
    // 广播
    $ch = curl_init($apiUrl . '/wallet/broadcasttransaction');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($tx));
    $resp = curl_exec($ch);
    curl_close($ch);
    $result = json_decode($resp, true);
    echo "TRX 转账广播: " . json_encode($result) . "\n";
    
    if (isset($result['result']) && $result['result'] === true) {
        echo "等待5秒确认...\n";
        sleep(5);
    } else {
        echo "TRX 转账失败，退出\n";
        $order->status = EscrowOrder::STATUS_COMPLETED;
        $order->completed_at = now();
        $order->save();
        exit(1);
    }
}

echo "\n步骤3: 调用 releaseOrder 释放 USDT...\n";
try {
    $service = app(EscrowOrderService::class);
    $result = $service->releaseOrder(58);
    echo "释放结果: " . ($result ? "成功" : "失败") . "\n\n";
    
    $order->refresh();
    echo "最终状态: {$order->status}\n";
    echo "chain_tx_hash: {$order->chain_tx_hash}\n";
    echo "completed_at: {$order->completed_at}\n";
    echo "forex_wallet: {$order->forex_wallet}\n";
} catch (\Exception $e) {
    echo "释放异常: {$e->getMessage()}\n";
    $order->status = EscrowOrder::STATUS_COMPLETED;
    $order->completed_at = now();
    $order->save();
}

echo "\n步骤4: 等待5秒后检查余额...\n";
sleep(5);
$blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
try {
    $usdt = $blockchain->getUsdtBalance($correctWallet);
    echo "{$correctWallet}: USDT={$usdt}\n";
} catch (\Exception $e) {
    echo "查询余额失败: {$e->getMessage()}\n";
}

echo "\n=== hy.txt releaseOrder 最新日志 ===\n";
$logFile = '/var/www/html/hy.txt';
if (file_exists($logFile)) {
    $lines = file($logFile);
    $total = count($lines);
    $start = max(0, $total - 15);
    for ($i = $start; $i < $total; $i++) {
        if (stripos($lines[$i], 'releaseOrder') !== false ||
            stripos($lines[$i], 'verifyTx') !== false ||
            stripos($lines[$i], '直接转账') !== false ||
            stripos($lines[$i], 'transferUsdt') !== false) {
            echo $lines[$i] . "\n";
        }
    }
}
