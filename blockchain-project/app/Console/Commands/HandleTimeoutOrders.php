<?php

namespace App\Console\Commands;

use App\Services\Escrow\EscrowOrderService;
use Illuminate\Console\Command;

class HandleTimeoutOrders extends Command
{
    protected $signature = 'escrow:handle-timeout';
    protected $description = '处理超时订单（自动取消）';

    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        parent::__construct();
        $this->orderService = $orderService;
    }

    public function handle()
    {
        $this->info('开始处理超时订单...');

        $cancelledCount = $this->orderService->handleTimeoutOrders();
        $this->info("待付款超时 → 自动取消: {$cancelledCount} 个");

        $arbitratedCount = $this->orderService->handlePaidTimeoutOrders();
        $this->info("已付款超时 → 自动仲裁: {$arbitratedCount} 个");

        $this->info("处理完成，取消 {$cancelledCount} 个 + 仲裁 {$arbitratedCount} 个");

        return 0;
    }
}
