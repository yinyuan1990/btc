<?php

namespace App\Services;

use App\Models\OtcMerchant;
use App\Models\BMerchantDepositLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Exception;

/**
 * 承兑商匹配引擎
 * 负责为订单匹配最优承兑商，并管理保证金锁定
 */
class MatchingEngine
{
    /**
     * 匹配承兑商
     *
     * @param string $orderType 订单类型 'buy' or 'sell'
     * @param float $amount 订单金额
     * @param array $paymentMethods 支付方式ID列表
     * @return OtcMerchant|null 匹配的承兑商
     */
    public function matchMerchant(string $orderType, float $amount, array $paymentMethods = []): ?OtcMerchant
    {
        try {
            Log::info('Matching merchant', [
                'order_type' => $orderType,
                'amount' => $amount,
                'payment_methods' => $paymentMethods,
            ]);

            // 构建查询
            $query = OtcMerchant::where('status', 'active')
                ->where('global_switch', true);

            // 根据订单类型筛选
            if ($orderType === 'buy') {
                // 买单：承兑商需要有足够的USDT余额
                $query->where('balance', '>=', $amount);
            } else {
                // 卖单：承兑商需要有足够的CNY余额
                // 这里假设有cny_balance字段，如果没有可以根据实际情况调整
                $query->where('balance', '>=', $amount);
            }

            // 如果指定了支付方式，筛选支持该支付方式的承兑商
            if (!empty($paymentMethods)) {
                $query->whereHas('user.payments', function ($q) use ($paymentMethods) {
                    $q->whereIn('id', $paymentMethods)
                      ->where('status', 1);
                });
            }

            // 获取候选承兑商列表
            $merchants = $query->get();

            if ($merchants->isEmpty()) {
                Log::warning('No available merchants found', [
                    'order_type' => $orderType,
                    'amount' => $amount,
                ]);
                return null;
            }

            // 计算每个承兑商的评分
            $scoredMerchants = $merchants->map(function ($merchant) use ($amount) {
                $score = $this->calculateMerchantScore($merchant, $amount);
                return [
                    'merchant' => $merchant,
                    'score' => $score,
                ];
            });

            // 按评分排序
            $scoredMerchants = $scoredMerchants->sortByDesc('score');

            // 选择评分最高的承兑商
            $selected = $scoredMerchants->first();

            if ($selected) {
                Log::info('Merchant matched', [
                    'merchant_id' => $selected['merchant']->id,
                    'score' => $selected['score'],
                ]);
                return $selected['merchant'];
            }

            return null;
        } catch (Exception $e) {
            Log::error('Match merchant failed', [
                'error' => $e->getMessage(),
                'order_type' => $orderType,
                'amount' => $amount,
            ]);
            return null;
        }
    }

    /**
     * 计算承兑商评分
     *
     * @param OtcMerchant $merchant 承兑商
     * @param float $amount 订单金额
     * @return float 评分
     */
    protected function calculateMerchantScore(OtcMerchant $merchant, float $amount): float
    {
        $score = 0;

        // 1. 余额充足度评分 (0-40分)
        // 余额越充足，评分越高
        $balanceRatio = $merchant->balance / max($amount, 1);
        $balanceScore = min(40, $balanceRatio * 10);
        $score += $balanceScore;

        // 2. 成交率评分 (0-30分)
        // 假设有completed_orders和total_orders字段
        $completionRate = $merchant->total_orders > 0 
            ? ($merchant->completed_orders / $merchant->total_orders) 
            : 0.5; // 新商户给予中等评分
        $score += $completionRate * 30;

        // 3. 响应速度评分 (0-20分)
        // 假设有average_response_time字段（秒）
        $responseTime = $merchant->average_response_time ?? 300; // 默认5分钟
        $responseScore = max(0, 20 - ($responseTime / 60)); // 每分钟扣1分
        $score += $responseScore;

        // 4. 负载均衡评分 (0-10分)
        // 当前进行中的订单越少，评分越高
        $activeOrders = $merchant->active_orders_count ?? 0;
        $loadScore = max(0, 10 - $activeOrders);
        $score += $loadScore;

        return $score;
    }

    /**
     * 锁定保证金
     *
     * @param int $merchantId 商户ID（B端商户或承兑商）
     * @param float $amount 锁定金额
     * @param int $orderId 订单ID
     * @return bool 是否成功
     */
    public function lockDeposit(int $merchantId, float $amount, int $orderId): bool
    {
        try {
            return DB::transaction(function () use ($merchantId, $amount, $orderId) {
                // 查询商户（这里假设是B端商户）
                $merchant = \App\Models\BMerchant::lockForUpdate()->find($merchantId);

                if (!$merchant) {
                    throw new Exception('商户不存在');
                }

                // 检查可用余额
                $availableBalance = $merchant->deposit_balance - $merchant->frozen_balance;
                if ($availableBalance < $amount) {
                    Log::warning('Insufficient deposit balance', [
                        'merchant_id' => $merchantId,
                        'available' => $availableBalance,
                        'required' => $amount,
                    ]);
                    return false;
                }

                // 增加冻结余额
                $merchant->frozen_balance += $amount;
                $merchant->save();

                // 创建锁定记录
                BMerchantDepositLock::create([
                    'merchant_id' => $merchantId,
                    'order_id' => $orderId,
                    'amount' => $amount,
                    'status' => 'locked',
                ]);

                Log::info('Deposit locked', [
                    'merchant_id' => $merchantId,
                    'order_id' => $orderId,
                    'amount' => $amount,
                ]);

                return true;
            });
        } catch (Exception $e) {
            Log::error('Lock deposit failed', [
                'error' => $e->getMessage(),
                'merchant_id' => $merchantId,
                'order_id' => $orderId,
            ]);
            return false;
        }
    }

    /**
     * 释放保证金
     *
     * @param int $merchantId 商户ID
     * @param int $orderId 订单ID
     * @return bool 是否成功
     */
    public function releaseDeposit(int $merchantId, int $orderId): bool
    {
        try {
            return DB::transaction(function () use ($merchantId, $orderId) {
                // 查找锁定记录
                $lock = BMerchantDepositLock::where('merchant_id', $merchantId)
                    ->where('order_id', $orderId)
                    ->where('status', 'locked')
                    ->lockForUpdate()
                    ->first();

                if (!$lock) {
                    Log::warning('Deposit lock not found', [
                        'merchant_id' => $merchantId,
                        'order_id' => $orderId,
                    ]);
                    return false;
                }

                // 查询商户
                $merchant = \App\Models\BMerchant::lockForUpdate()->find($merchantId);

                if (!$merchant) {
                    throw new Exception('商户不存在');
                }

                // 减少冻结余额
                $merchant->frozen_balance -= $lock->amount;
                // 确保不会出现负数
                $merchant->frozen_balance = max(0, $merchant->frozen_balance);
                $merchant->save();

                // 更新锁定记录状态
                $lock->status = 'released';
                $lock->released_at = now();
                $lock->save();

                Log::info('Deposit released', [
                    'merchant_id' => $merchantId,
                    'order_id' => $orderId,
                    'amount' => $lock->amount,
                ]);

                return true;
            });
        } catch (Exception $e) {
            Log::error('Release deposit failed', [
                'error' => $e->getMessage(),
                'merchant_id' => $merchantId,
                'order_id' => $orderId,
            ]);
            return false;
        }
    }

    /**
     * 批量释放保证金
     *
     * @param array $orderIds 订单ID列表
     * @return int 成功释放的数量
     */
    public function batchReleaseDeposit(array $orderIds): int
    {
        $successCount = 0;

        foreach ($orderIds as $orderId) {
            // 查找锁定记录
            $lock = BMerchantDepositLock::where('order_id', $orderId)
                ->where('status', 'locked')
                ->first();

            if ($lock && $this->releaseDeposit($lock->merchant_id, $orderId)) {
                $successCount++;
            }
        }

        return $successCount;
    }
}
