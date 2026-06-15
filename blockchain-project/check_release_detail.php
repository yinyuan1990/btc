<?php
require_once __DIR__ . '/vendor/autoload.php';
$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\EscrowOrder;

$order = EscrowOrder::find(58);
echo "=== 订单 #58 释放诊断 ===\n";
echo "order_no: {$order->order_no}\n";
echo "status: {$order->status}\n";
echo "source: {$order->source}\n";
echo "member_id: {$order->member_id}\n";
echo "merchant_id: {$order->merchant_id}\n";
echo "forex_wallet: {$order->forex_wallet}\n";
echo "chain_tx_hash: {$order->chain_tx_hash}\n";
echo "completed_at: {$order->completed_at}\n\n";

// 检查 hy.txt 中 releaseOrder 相关日志
echo "=== hy.txt 中 releaseOrder 日志 ===\n";
$logFile = '/var/www/html/hy.txt';
if (file_exists($logFile)) {
    $content = file_get_contents($logFile);
    $lines = explode("\n", $content);
    foreach ($lines as $line) {
        if (stripos($line, 'releaseOrder') !== false || stripos($line, 'release') !== false) {
            echo $line . "\n";
        }
    }
} else {
    echo "hy.txt 不存在\n";
}

echo "\n=== 尝试通过 API 查询链上锁定交易详情 ===\n";
$lockTxHash = $order->chain_tx_hash;
if ($lockTxHash) {
    $url = "https://api.shasta.trongrid.io/wallet/gettransactionbyid";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['value' => $lockTxHash]));
    $resp = curl_exec($ch);
    curl_close($ch);
    $tx = json_decode($resp, true);
    
    if (isset($tx['raw_data']['contract'][0]['parameter']['value']['data'])) {
        $data = $tx['raw_data']['contract'][0]['parameter']['value']['data'];
        echo "Lock TX data (hex): " . substr($data, 0, 200) . "...\n";
        $methodSig = substr($data, 0, 8);
        echo "Method signature: 0x{$methodSig}\n";
        
        // lockFromMerchantPool(uint256,address,address,uint256)
        // 解析参数
        $params = substr($data, 8);
        $orderId = hexdec(substr($params, 0, 64));
        $merchantHex = substr($params, 64, 64);
        $buyerHex = substr($params, 128, 64);
        $amountHex = substr($params, 192, 64);
        
        echo "OrderId (from contract): {$orderId}\n";
        echo "Merchant address hex: {$merchantHex}\n";
        echo "Buyer address hex: {$buyerHex}\n";
        echo "Amount hex: {$amountHex}\n";
        echo "Amount decimal: " . hexdec(ltrim($amountHex, '0')) . " sun\n";
        
        // 检查buyer地址是否为空
        $buyerClean = ltrim($buyerHex, '0');
        echo "Buyer clean: {$buyerClean}\n";
        if (empty($buyerClean) || $buyerClean === '0') {
            echo "!!! BUYER ADDRESS IS ZERO/EMPTY - 这就是问题所在 !!!\n";
        }
    } else {
        echo "无法解析交易数据\n";
        echo "Response: " . substr($resp, 0, 500) . "\n";
    }
    
    // 检查交易执行结果
    echo "\n=== 查询交易执行信息 ===\n";
    $url2 = "https://api.shasta.trongrid.io/wallet/gettransactioninfobyid";
    $ch2 = curl_init($url2);
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_POST, true);
    curl_setopt($ch2, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch2, CURLOPT_POSTFIELDS, json_encode(['value' => $lockTxHash]));
    $resp2 = curl_exec($ch2);
    curl_close($ch2);
    $txInfo = json_decode($resp2, true);
    echo "Receipt result: " . ($txInfo['receipt']['result'] ?? 'N/A') . "\n";
    echo "contractResult: " . (isset($txInfo['contractResult']) ? substr(implode(',', $txInfo['contractResult']), 0, 100) : 'N/A') . "\n";
}

// 查最新几条订单看有没有 release tx hash
echo "\n=== 所有订单的 chain_tx_hash ===\n";
$orders = EscrowOrder::where('id', '>=', 55)->get();
foreach ($orders as $o) {
    echo "ID={$o->id} | status={$o->status} | chain_tx={$o->chain_tx_hash} | source={$o->source} | forex_wallet={$o->forex_wallet}\n";
}

// 检查有没有 release_tx_hash 字段
echo "\n=== escrow_orders 表结构（找release相关字段） ===\n";
$cols = \DB::select("SHOW COLUMNS FROM escrow_orders");
foreach ($cols as $col) {
    if (stripos($col->Field, 'release') !== false || stripos($col->Field, 'tx') !== false || stripos($col->Field, 'hash') !== false) {
        echo "{$col->Field}: {$col->Type}\n";
    }
}
