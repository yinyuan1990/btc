<?php

namespace App\Console\Commands;

use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OrderChat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 聊天记录归档任务
 * - 订单完成后保留3个月（90天）
 * - 3个月后自动删除（但保留图片证据）
 */
class PruneOrderChats extends Command
{
    protected $signature = 'escrow:prune-chats';
    protected $description = '清理超过3个月的订单聊天记录（保留图片证据）';

    public function handle()
    {
        $this->info('开始清理超过3个月的聊天记录...');

        // 清理订单完成后超过90天的聊天记录（保留图片证据）
        $ninetyDaysAgo = now()->subDays(90);
        $completedOrders90Days = EscrowOrder::where('status', EscrowOrder::STATUS_COMPLETED)
            ->where('completed_at', '<=', $ninetyDaysAgo)
            ->whereNotNull('completed_at')
            ->pluck('id');

        $deletedCount = 0;
        $imageCount = 0;
        
        foreach ($completedOrders90Days as $orderId) {
            // 删除文本消息，但保留图片消息
            $textMessages = OrderChat::where('order_id', $orderId)
                ->where('msg_type', OrderChat::MSG_TEXT)
                ->get();
            
            $imageMessages = OrderChat::where('order_id', $orderId)
                ->where('msg_type', OrderChat::MSG_IMAGE)
                ->get();
            
            // 删除文本消息
            foreach ($textMessages as $msg) {
                $msg->delete();
                $deletedCount++;
            }
            
            // 标记图片消息为已归档（保留但不显示在聊天列表）
            foreach ($imageMessages as $msg) {
                $msg->update([
                    'is_archived' => 1,
                    'archived_at' => now(),
                    'archive_storage' => 'evidence_storage', // 证据存储
                ]);
                $imageCount++;
            }
        }

        $this->info("清理完成！删除文本消息: {$deletedCount} 条，保留图片证据: {$imageCount} 条");

        return 0;
    }
}
