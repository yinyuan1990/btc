<?php

namespace App\Console\Commands;

use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\ContractService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncChainStatus extends Command
{
    protected $signature = 'escrow:sync-chain-status';
    protected $description = '同步链上链下订单状态，检测不一致';

    protected ContractService $contractService;

    public function __construct(ContractService $contractService)
    {
        parent::__construct();
        $this->contractService = $contractService;
    }

    public function handle(): int
    {
        $this->info('开始同步链上链下状态...');

        // 获取所有非终态订单
        $orders = EscrowOrder::whereNotIn('status', [
            EscrowOrder::STATUS_COMPLETED,
            EscrowOrder::STATUS_CANCELLED,
        ])->whereNotNull('chain_order_id')->get();

        $inconsistentCount = 0;

        foreach ($orders as $order) {
            try {
                $chainOrder = $this->contractService->getOrder($order->id);

                if (empty($chainOrder)) {
                    continue;
                }

                $chainStatus = $this->mapChainStatus($chainOrder['status'] ?? null);

                if ($chainStatus !== null && $chainStatus !== $order->status) {
                    $inconsistentCount++;

                    Log::warning('Chain status inconsistency detected', [
                        'order_id' => $order->id,
                        'db_status' => $order->status,
                        'chain_status' => $chainStatus,
                    ]);

                    $this->warn("订单 {$order->id}: 数据库状态={$order->status}, 链上状态={$chainStatus}");

                    // 触发告警（可接入钉钉/企业微信等）
                    $this->triggerAlert($order, $chainStatus);
                }
            } catch (\Exception $e) {
                Log::error('Failed to sync chain status', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("同步完成，发现 {$inconsistentCount} 个状态不一致");

        return $inconsistentCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * 映射链上状态到数据库状态
     */
    protected function mapChainStatus($chainStatus): ?int
    {
        $map = [
            0 => EscrowOrder::STATUS_PENDING,
            1 => EscrowOrder::STATUS_LOCKED,
            2 => EscrowOrder::STATUS_COMPLETED,
            3 => EscrowOrder::STATUS_CANCELLED,
            4 => EscrowOrder::STATUS_ARBITRATING,
        ];

        return $map[$chainStatus] ?? null;
    }

    /**
     * 触发告警
     */
    protected function triggerAlert(EscrowOrder $order, int $chainStatus): void
    {
        // 可以接入钉钉、企业微信等告警渠道
        $message = sprintf(
            "[托管订单状态不一致告警]\n订单ID: %d\n订单号: %s\n数据库状态: %s\n链上状态: %d\n时间: %s",
            $order->id,
            $order->order_no,
            $order->status_text,
            $chainStatus,
            now()->toDateTimeString()
        );

        Log::alert($message);
    }
}
