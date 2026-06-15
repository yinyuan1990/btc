<?php

namespace App\Services;

use App\Models\Escrow\ProfitShare;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 分润服务 - 处理手续费分润
 */
class ProfitShareService
{
    protected ConfigService $configService;

    public function __construct(ConfigService $configService)
    {
        $this->configService = $configService;
    }

    /**
     * 分配手续费
     * 
     * @param int $orderId 订单ID
     * @param string $feeAmount 手续费金额
     * @param string $feeType 手续费类型 (buy/sell/withdraw)
     * @return array 分润结果
     */
    public function distributeFee(int $orderId, string $feeAmount, string $feeType): array
    {
        $config = $this->configService->getProfitConfig();

        // 如果未配置分润，全部归平台
        if (empty($config['addresses']) || empty($config['rates'])) {
            Log::info('No profit share config, all fee goes to platform', [
                'order_id' => $orderId,
                'fee_amount' => $feeAmount,
            ]);

            return [
                'total_fee' => $feeAmount,
                'shares' => [],
                'platform_amount' => $feeAmount,
            ];
        }

        return DB::transaction(function () use ($orderId, $feeAmount, $feeType, $config) {
            $shares = [];
            $totalDistributed = '0';

            // 验证配置
            if (count($config['addresses']) !== count($config['rates'])) {
                throw new \Exception('分润地址和比例数量不匹配');
            }

            // 验证比例总和
            $totalRate = array_sum($config['rates']);
            if ($totalRate > 100) {
                throw new \Exception('分润比例总和不能超过100%');
            }

            // 按比例分配
            foreach ($config['addresses'] as $index => $address) {
                $rate = $config['rates'][$index];
                
                if ($rate <= 0) {
                    continue;
                }

                // 计算分润金额
                $shareAmount = bcmul(
                    $feeAmount,
                    bcdiv((string)$rate, '100', 6),
                    6
                );

                // 记录分润
                ProfitShare::create([
                    'order_id' => $orderId,
                    'address' => $address,
                    'amount' => $shareAmount,
                    'rate' => $rate,
                    'fee_type' => $feeType,
                    'status' => ProfitShare::STATUS_PENDING,
                    'created_at' => now(),
                ]);

                $shares[] = [
                    'address' => $address,
                    'rate' => $rate,
                    'amount' => $shareAmount,
                ];

                $totalDistributed = bcadd($totalDistributed, $shareAmount, 6);
            }

            // 剩余部分归平台
            $platformAmount = bcsub($feeAmount, $totalDistributed, 6);

            Log::info('Fee distributed', [
                'order_id' => $orderId,
                'total_fee' => $feeAmount,
                'distributed' => $totalDistributed,
                'platform' => $platformAmount,
                'shares_count' => count($shares),
            ]);

            return [
                'total_fee' => $feeAmount,
                'shares' => $shares,
                'platform_amount' => $platformAmount,
                'total_distributed' => $totalDistributed,
            ];
        });
    }

    /**
     * 执行分润转账（调用区块链）
     * 
     * @param int $shareId 分润记录ID
     * @return bool
     */
    public function executeShare(int $shareId): bool
    {
        return DB::transaction(function () use ($shareId) {
            $share = ProfitShare::lockForUpdate()->findOrFail($shareId);

            if ($share->status !== ProfitShare::STATUS_PENDING) {
                throw new \Exception('分润状态不允许执行');
            }

            try {
                // TODO: 调用区块链转账
                // $txHash = $this->contractService->transfer($share->address, $share->amount);

                $share->status = ProfitShare::STATUS_COMPLETED;
                $share->tx_hash = 'mock_tx_hash_' . time(); // 临时mock
                $share->completed_at = now();
                $share->save();

                Log::info('Profit share executed', [
                    'share_id' => $shareId,
                    'address' => $share->address,
                    'amount' => $share->amount,
                ]);

                return true;
            } catch (\Exception $e) {
                $share->status = ProfitShare::STATUS_FAILED;
                $share->error_message = $e->getMessage();
                $share->save();

                Log::error('Profit share failed', [
                    'share_id' => $shareId,
                    'error' => $e->getMessage(),
                ]);

                throw $e;
            }
        });
    }

    /**
     * 批量执行待处理的分润
     * 
     * @param int $limit 每次处理数量
     * @return int 处理数量
     */
    public function executePendingShares(int $limit = 100): int
    {
        $shares = ProfitShare::where('status', ProfitShare::STATUS_PENDING)
            ->orderBy('created_at', 'asc')
            ->limit($limit)
            ->get();

        $successCount = 0;

        foreach ($shares as $share) {
            try {
                $this->executeShare($share->id);
                $successCount++;
            } catch (\Exception $e) {
                Log::error('Failed to execute profit share', [
                    'share_id' => $share->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $successCount;
    }

    /**
     * 获取分润统计
     * 
     * @param string $startDate 开始日期
     * @param string $endDate 结束日期
     * @return array
     */
    public function getStatistics(string $startDate, string $endDate): array
    {
        $query = ProfitShare::whereBetween('created_at', [$startDate, $endDate]);

        $total = $query->sum('amount');
        $completed = $query->where('status', ProfitShare::STATUS_COMPLETED)->sum('amount');
        $pending = $query->where('status', ProfitShare::STATUS_PENDING)->sum('amount');
        $failed = $query->where('status', ProfitShare::STATUS_FAILED)->sum('amount');

        // 按地址统计
        $byAddress = ProfitShare::whereBetween('created_at', [$startDate, $endDate])
            ->select('address', DB::raw('SUM(amount) as total_amount'), DB::raw('COUNT(*) as count'))
            ->groupBy('address')
            ->get()
            ->toArray();

        return [
            'total_amount' => $total,
            'completed_amount' => $completed,
            'pending_amount' => $pending,
            'failed_amount' => $failed,
            'by_address' => $byAddress,
        ];
    }
}
