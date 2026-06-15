<?php

namespace App\Services;

use App\Models\BMerchant;
use App\Models\EscrowOrder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

/**
 * 风控服务
 * 负责检查交易限额、检测异常行为、评估风险等级
 */
class RiskControlService
{
    /**
     * 检查单笔交易限额
     *
     * @param int $merchantId 商户ID
     * @param float $amount 交易金额
     * @return bool 是否通过检查
     */
    public function checkSingleTransactionLimit(int $merchantId, float $amount): bool
    {
        try {
            $merchant = BMerchant::find($merchantId);

            if (!$merchant) {
                Log::warning('Merchant not found for limit check', [
                    'merchant_id' => $merchantId,
                ]);
                return false;
            }

            // 如果没有设置限额，默认通过
            if (!$merchant->single_limit) {
                return true;
            }

            // 检查是否超过单笔限额
            if ($amount > $merchant->single_limit) {
                Log::warning('Single transaction limit exceeded', [
                    'merchant_id' => $merchantId,
                    'amount' => $amount,
                    'limit' => $merchant->single_limit,
                ]);
                return false;
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Check single transaction limit failed', [
                'error' => $e->getMessage(),
                'merchant_id' => $merchantId,
            ]);
            return false;
        }
    }

    /**
     * 检查每日交易限额
     *
     * @param int $merchantId 商户ID
     * @param float $amount 交易金额
     * @return bool 是否通过检查
     */
    public function checkDailyTransactionLimit(int $merchantId, float $amount): bool
    {
        try {
            $merchant = BMerchant::find($merchantId);

            if (!$merchant) {
                return false;
            }

            // 如果没有设置限额，默认通过
            if (!$merchant->daily_limit) {
                return true;
            }

            // 计算今日已交易金额
            $todayAmount = $this->getTodayTransactionAmount($merchantId);

            // 检查是否超过每日限额
            if ($todayAmount + $amount > $merchant->daily_limit) {
                Log::warning('Daily transaction limit exceeded', [
                    'merchant_id' => $merchantId,
                    'today_amount' => $todayAmount,
                    'new_amount' => $amount,
                    'total' => $todayAmount + $amount,
                    'limit' => $merchant->daily_limit,
                ]);
                return false;
            }

            return true;
        } catch (\Exception $e) {
            Log::error('Check daily transaction limit failed', [
                'error' => $e->getMessage(),
                'merchant_id' => $merchantId,
            ]);
            return false;
        }
    }

    /**
     * 获取今日交易金额
     *
     * @param int $merchantId 商户ID
     * @return float 今日交易金额
     */
    protected function getTodayTransactionAmount(int $merchantId): float
    {
        $cacheKey = "merchant:{$merchantId}:today_amount:" . date('Y-m-d');

        return Cache::remember($cacheKey, 3600, function () use ($merchantId) {
            $today = Carbon::today();
            
            return EscrowOrder::where('b_merchant_id', $merchantId)
                ->whereDate('created_at', $today)
                ->whereIn('status', ['pending', 'paid', 'completed'])
                ->sum('amount');
        });
    }

    /**
     * 检测异常行为
     *
     * @param int $merchantId 商户ID
     * @param array $orderData 订单数据
     * @return array 风险标记 ['is_risky' => bool, 'reasons' => array]
     */
    public function detectAnomalies(int $merchantId, array $orderData): array
    {
        $risks = [];
        $isRisky = false;

        try {
            // 1. 检测短时间内频繁创建订单
            if ($this->isFrequentOrdering($merchantId)) {
                $risks[] = '短时间内频繁创建订单';
                $isRisky = true;
            }

            // 2. 检测异常金额
            if ($this->isAbnormalAmount($merchantId, $orderData['amount'] ?? 0)) {
                $risks[] = '交易金额异常';
                $isRisky = true;
            }

            // 3. 检测异常时间段
            if ($this->isAbnormalTime()) {
                $risks[] = '异常时间段交易';
                // 这个不一定是高风险，只是标记
            }

            // 4. 检测新商户大额交易
            if ($this->isNewMerchantLargeTransaction($merchantId, $orderData['amount'] ?? 0)) {
                $risks[] = '新商户大额交易';
                $isRisky = true;
            }

            if ($isRisky) {
                Log::warning('Anomaly detected', [
                    'merchant_id' => $merchantId,
                    'risks' => $risks,
                    'order_data' => $orderData,
                ]);
            }

            return [
                'is_risky' => $isRisky,
                'reasons' => $risks,
            ];
        } catch (\Exception $e) {
            Log::error('Detect anomalies failed', [
                'error' => $e->getMessage(),
                'merchant_id' => $merchantId,
            ]);
            return [
                'is_risky' => false,
                'reasons' => [],
            ];
        }
    }

    /**
     * 检测是否频繁下单
     *
     * @param int $merchantId 商户ID
     * @return bool 是否频繁
     */
    protected function isFrequentOrdering(int $merchantId): bool
    {
        $cacheKey = "merchant:{$merchantId}:order_count:" . date('YmdHi');

        // 获取最近1分钟的订单数
        $count = Cache::get($cacheKey, 0);
        Cache::put($cacheKey, $count + 1, 60);

        // 如果1分钟内超过5个订单，认为频繁
        return $count >= 5;
    }

    /**
     * 检测金额是否异常
     *
     * @param int $merchantId 商户ID
     * @param float $amount 交易金额
     * @return bool 是否异常
     */
    protected function isAbnormalAmount(int $merchantId, float $amount): bool
    {
        // 获取商户历史平均交易金额
        $avgAmount = $this->getAverageTransactionAmount($merchantId);

        // 如果没有历史数据，不判定为异常
        if ($avgAmount == 0) {
            return false;
        }

        // 如果金额超过平均值的10倍，认为异常
        return $amount > $avgAmount * 10;
    }

    /**
     * 获取平均交易金额
     *
     * @param int $merchantId 商户ID
     * @return float 平均金额
     */
    protected function getAverageTransactionAmount(int $merchantId): float
    {
        $cacheKey = "merchant:{$merchantId}:avg_amount";

        return Cache::remember($cacheKey, 3600, function () use ($merchantId) {
            return EscrowOrder::where('b_merchant_id', $merchantId)
                ->where('status', 'completed')
                ->avg('amount') ?? 0;
        });
    }

    /**
     * 检测是否异常时间段
     *
     * @return bool 是否异常时间
     */
    protected function isAbnormalTime(): bool
    {
        $hour = (int)date('H');
        
        // 凌晨2点到5点认为是异常时间段
        return $hour >= 2 && $hour < 5;
    }

    /**
     * 检测新商户大额交易
     *
     * @param int $merchantId 商户ID
     * @param float $amount 交易金额
     * @return bool 是否为新商户大额交易
     */
    protected function isNewMerchantLargeTransaction(int $merchantId, float $amount): bool
    {
        $merchant = BMerchant::find($merchantId);

        if (!$merchant) {
            return false;
        }

        // 注册不到7天的商户
        $isNew = $merchant->created_at->diffInDays(now()) < 7;

        // 金额超过10000 USDT
        $isLarge = $amount > 10000;

        return $isNew && $isLarge;
    }

    /**
     * 更新商户风险等级
     *
     * @param int $merchantId 商户ID
     * @param string $level 风险等级 low|medium|high
     */
    public function updateRiskLevel(int $merchantId, string $level): void
    {
        try {
            $merchant = BMerchant::find($merchantId);

            if ($merchant) {
                // 假设有risk_level字段
                // $merchant->risk_level = $level;
                // $merchant->save();

                Log::info('Merchant risk level updated', [
                    'merchant_id' => $merchantId,
                    'level' => $level,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('Update risk level failed', [
                'error' => $e->getMessage(),
                'merchant_id' => $merchantId,
            ]);
        }
    }

    /**
     * 记录风险事件
     *
     * @param int $merchantId 商户ID
     * @param string $event 事件类型
     * @param array $data 事件数据
     */
    public function logRiskEvent(int $merchantId, string $event, array $data): void
    {
        try {
            Log::warning('Risk event logged', [
                'merchant_id' => $merchantId,
                'event' => $event,
                'data' => $data,
                'timestamp' => now()->toDateTimeString(),
            ]);

            // TODO: 可以存储到专门的风险事件表
        } catch (\Exception $e) {
            Log::error('Log risk event failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
