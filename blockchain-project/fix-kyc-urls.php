<?php

/**
 * 修复KYC图片URL
 * 将localhost URL替换为实际服务器IP
 */

require __DIR__.'/vendor/autoload.php';

$app = require_once __DIR__.'/bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use App\Models\Escrow\OtcMerchant;
use Illuminate\Support\Facades\DB;

echo "开始修复KYC图片URL...\n\n";

$oldDomain = 'http://localhost:8000';
$newDomain = 'http://43.163.117.235';

// 查找所有包含localhost的记录
$merchants = OtcMerchant::where(function($query) use ($oldDomain) {
    $query->where('id_card_front', 'like', $oldDomain . '%')
          ->orWhere('id_card_back', 'like', $oldDomain . '%')
          ->orWhere('id_card_hand', 'like', $oldDomain . '%')
          ->orWhere('business_license', 'like', $oldDomain . '%');
})->get();

echo "找到 {$merchants->count()} 条需要修复的记录\n\n";

$fixed = 0;
foreach ($merchants as $merchant) {
    $updated = false;
    $changes = [];
    
    if (str_starts_with($merchant->id_card_front, $oldDomain)) {
        $old = $merchant->id_card_front;
        $merchant->id_card_front = str_replace($oldDomain, $newDomain, $merchant->id_card_front);
        $changes[] = "id_card_front: {$old} -> {$merchant->id_card_front}";
        $updated = true;
    }
    
    if (str_starts_with($merchant->id_card_back, $oldDomain)) {
        $old = $merchant->id_card_back;
        $merchant->id_card_back = str_replace($oldDomain, $newDomain, $merchant->id_card_back);
        $changes[] = "id_card_back: {$old} -> {$merchant->id_card_back}";
        $updated = true;
    }
    
    if (str_starts_with($merchant->id_card_hand, $oldDomain)) {
        $old = $merchant->id_card_hand;
        $merchant->id_card_hand = str_replace($oldDomain, $newDomain, $merchant->id_card_hand);
        $changes[] = "id_card_hand: {$old} -> {$merchant->id_card_hand}";
        $updated = true;
    }
    
    if ($merchant->business_license && str_starts_with($merchant->business_license, $oldDomain)) {
        $old = $merchant->business_license;
        $merchant->business_license = str_replace($oldDomain, $newDomain, $merchant->business_license);
        $changes[] = "business_license: {$old} -> {$merchant->business_license}";
        $updated = true;
    }
    
    if ($updated) {
        $merchant->save();
        $fixed++;
        echo "修复承兑商 #{$merchant->id} (用户ID: {$merchant->user_id}):\n";
        foreach ($changes as $change) {
            echo "  - {$change}\n";
        }
        echo "\n";
    }
}

echo "\n修复完成！共修复 {$fixed} 条记录\n";
