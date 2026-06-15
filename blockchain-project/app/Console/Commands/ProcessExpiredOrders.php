<?php

namespace App\Console\Commands;

use App\Services\Escrow\EscrowOrderService;
use Illuminate\Console\Command;

class ProcessExpiredOrders extends Command
{
    protected $signature = 'orders:process-expired';
    protected $description = '处理超时订单（复用 escrow:handle-timeout 逻辑）';

    public function handle()
    {
        $this->info('orders:process-expired → 委托给 EscrowOrderService');

        try {
            $service = app(EscrowOrderService::class);

            $cancelledCount = $service->handleTimeoutOrders();
            $this->info("待付款超时 → 自动取消: {$cancelledCount} 个");

            $arbitratedCount = $service->handlePaidTimeoutOrders();
            $this->info("已付款超时 → 自动仲裁: {$arbitratedCount} 个");
        } catch (\Exception $e) {
            $this->error('处理失败: ' . $e->getMessage());
            \Log::error('orders:process-expired failed', ['error' => $e->getMessage()]);
        }

        return 0;
    }
}
