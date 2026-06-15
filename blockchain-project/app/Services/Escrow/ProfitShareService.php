<?php

namespace App\Services\Escrow;

use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\ProfitShareConfig;
use App\Models\Escrow\ProfitShareLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 分润服务
 */
class ProfitShareService
{
    protected ContractService $contractService;

    public function __construct(ContractService $contractService)
    {
        $this->contractService = $contractService;
    }

    /**
     * 计算订单手续费
     */
    public function calculateFee(EscrowOrder $order): string
    {
        $feeRate = config('escrow.fee.rate', 0.001); // 默认0.1%
        return bcmul($order->usdt_amount, (string) $feeRate, 6);
    }

    /**
     * 执行分润
     */
    public function executeProfitShare(EscrowOrder $order): bool
    {
        return DB::transaction(function () use ($order) {
            // 计算手续费
            $feeAmount = $this->calculateFee($order);

            if (bccomp($feeAmount, '0', 6) <= 0) {
                return true; // 无手续费，跳过分润
            }

            // 获取分润配置
            $config = ProfitShareConfig::latest()->first();

            if (!$config) {
                Log::warning('分润配置不存在，跳过分润', ['order_id' => $order->id]);
                return true;
            }

            $addresses = json_decode($config->addresses, true);
            $rates = json_decode($config->rates, true);

            if (empty($addresses) || empty($rates)) {
                Log::warning('分润配置为空，跳过分润', ['order_id' => $order->id]);
                return true;
            }

            // 验证比例总和
            $totalRate = array_sum($rates);
            if ($totalRate != 1000) {
                throw new \Exception('分润比例总和必须为1000');
            }

            // 计算每个地址的分润金额
            $profitList = [];
            foreach ($addresses as $index => $address) {
                $amount = bcmul($feeAmount, (string) ($rates[$index] / 1000), 6);
                $profitList[] = [
                    'address' => $address,
                    'amount' => $amount,
                ];
            }

            // 调用合约执行分润
            try {
                $txHash = $this->contractService->distributeProfitShare($order->id, $feeAmount);

                // 记录分润日志
                foreach ($profitList as $profit) {
                    ProfitShareLog::create([
                        'order_id' => $order->id,
                        'address' => $profit['address'],
                        'amount' => $profit['amount'],
                        'tx_hash' => $txHash,
                        'status' => 1,
                    ]);
                }

                Log::info('分润执行成功', [
                    'order_id' => $order->id,
                    'fee_amount' => $feeAmount,
                    'profit_list' => $profitList,
                    'tx_hash' => $txHash,
                ]);

                return true;
            } catch (\Exception $e) {
                Log::error('分润执行失败', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);

                // 记录失败日志
                foreach ($profitList as $profit) {
                    ProfitShareLog::create([
                        'order_id' => $order->id,
                        'address' => $profit['address'],
                        'amount' => $profit['amount'],
                        'status' => 0,
                        'error_msg' => $e->getMessage(),
                    ]);
                }

                throw $e;
            }
        });
    }

    /**
     * 配置分润规则
     */
    public function setProfitShareConfig(array $addresses, array $rates): bool
    {
        // 验证参数
        if (count($addresses) !== count($rates)) {
            throw new \Exception('地址数量和比例数量不匹配');
        }

        if (count($addresses) > 10) {
            throw new \Exception('分润地址数量不能超过10个');
        }

        $totalRate = array_sum($rates);
        if ($totalRate != 1000) {
            throw new \Exception('分润比例总和必须为1000（千分制）');
        }

        // 验证地址格式
        foreach ($addresses as $address) {
            if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $address)) {
                throw new \Exception("无效的钱包地址: {$address}");
            }
        }

        // 保存配置
        ProfitShareConfig::create([
            'addresses' => json_encode($addresses),
            'rates' => json_encode($rates),
        ]);

        // 同步到合约
        try {
            $this->contractService->setProfitShare($addresses, $rates);
            Log::info('分润配置已同步到合约', [
                'addresses' => $addresses,
                'rates' => $rates,
            ]);
        } catch (\Exception $e) {
            Log::error('分润配置同步到合约失败', [
                'error' => $e->getMessage(),
            ]);
        }

        return true;
    }

    /**
     * 获取当前分润配置
     */
    public function getProfitShareConfig(): ?array
    {
        $config = ProfitShareConfig::latest()->first();

        if (!$config) {
            return null;
        }

        return [
            'addresses' => json_decode($config->addresses, true),
            'rates' => json_decode($config->rates, true),
            'created_at' => $config->created_at->toIso8601String(),
        ];
    }

    /**
     * 获取分润统计
     */
    public function getProfitStats(string $startDate = null, string $endDate = null): array
    {
        $query = ProfitShareLog::where('status', 1);

        if ($startDate) {
            $query->where('created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        $logs = $query->get();

        $stats = [
            'total_count' => $logs->count(),
            'total_amount' => $logs->sum('amount'),
            'by_address' => [],
        ];

        foreach ($logs->groupBy('address') as $address => $addressLogs) {
            $stats['by_address'][$address] = [
                'count' => $addressLogs->count(),
                'amount' => $addressLogs->sum('amount'),
            ];
        }

        return $stats;
    }
}
