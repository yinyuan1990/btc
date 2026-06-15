<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderPoolMatchingService;
use Illuminate\Console\Command;

class SyncOrderStatus extends Command
{
    protected $signature = 'order:sync-status';
    protected $description = '同步订单状态到撮合引擎';

    public function handle(OrderPoolMatchingService $service)
    {
        $this->info('开始同步订单状态...');

        // 查询所有待处理的订单
        $orders = Order::whereIn('status', ['pending', 'partial', 'matched'])
            ->get();

        $successCount = 0;
        $failCount = 0;

        foreach ($orders as $order) {
            $result = $service->syncOrderStatus($order->id);
            
            if ($result['success']) {
                $successCount++;
                $this->info("订单 {$order->id} 同步成功");
            } else {
                $failCount++;
                $this->error("订单 {$order->id} 同步失败: {$result['error']}");
            }
        }

        $this->info("同步完成！成功: {$successCount}, 失败: {$failCount}");
    }
}
