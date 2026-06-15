<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderPoolMatchingService;
use Illuminate\Console\Command;

class HandleOrderTimeout extends Command
{
    protected $signature = 'order:handle-timeout {--minutes=30}';
    protected $description = '处理超时订单';

    public function handle(OrderPoolMatchingService $service)
    {
        $timeoutMinutes = $this->option('minutes');
        $this->info("开始处理超时订单（超时时间: {$timeoutMinutes}分钟）...");

        // 查询可能超时的订单
        $cutoffTime = now()->subMinutes($timeoutMinutes);
        $orders = Order::whereIn('status', ['pending', 'partial'])
            ->where('created_at', '<=', $cutoffTime)
            ->get();

        $timeoutCount = 0;
        $skipCount = 0;

        foreach ($orders as $order) {
            $result = $service->handleTimeout($order->id, $timeoutMinutes);
            
            if ($result['success'] && $result['message'] === '订单已超时取消') {
                $timeoutCount++;
                $this->warn("订单 {$order->id} 已超时取消");
            } else {
                $skipCount++;
            }
        }

        $this->info("处理完成！超时取消: {$timeoutCount}, 跳过: {$skipCount}");
    }
}
