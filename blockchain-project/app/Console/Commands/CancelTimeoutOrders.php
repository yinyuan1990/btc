<?php

namespace App\Console\Commands;

use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Console\Command;

class CancelTimeoutOrders extends Command
{
    protected $signature = 'escrow:cancel-timeout';
    protected $description = '取消超时订单';

    public function handle(EscrowOrderService $orderService)
    {
        $timeout = config('escrow.order_timeout', 30);

        $orders = EscrowOrder::whereIn('status', [
            EscrowOrder::STATUS_PENDING,
            EscrowOrder::STATUS_LOCKED,
        ])
            ->where('created_at', '<', now()->subMinutes($timeout))
            ->get();

        $count = 0;
        foreach ($orders as $order) {
            try {
                $orderService->cancelOrder($order->id);
                $count++;
                $this->info("订单 {$order->order_no} 已取消");
            } catch (\Exception $e) {
                $this->error("订单 {$order->order_no} 取消失败: {$e->getMessage()}");
            }
        }

        $this->info("共取消 {$count} 个超时订单");
    }
}
