<?php

namespace App\Services;

use App\Models\Merchant;
use App\Models\MerchantListing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 商户撮合服务
 * 根据用户需求匹配最优承兑商
 */
class MerchantMatchingService
{
    /**
     * 撮合商户
     * 
     * @param float $amount 交易金额
     * @param string $type 交易类型 buy_usdt|sell_usdt
     * @param array $paymentMethods 支付方式偏好 ['alipay', 'wechat', 'bank']
     * @return array|null
     */
    public function matchMerchant(float $amount, string $type, array $paymentMethods = [])
    {
        Log::info('开始商户撮合', [
            'amount' => $amount,
            'type' => $type,
            'payment_methods' => $paymentMethods
        ]);

        // 1. 筛选候选商户
        $candidates = $this->filterCandidates($amount, $type, $paymentMethods);

        if ($candidates->isEmpty()) {
            Log::warning('没有符合条件的商户');
            return null;
        }

        // 2. 计算优先级分数
        $scoredCandidates = $this->calculateScores($candidates);

        // 3. 选择最优商户
        $bestMerchant = $scoredCandidates->first();

        // 4. 锁定商户额度
        $locked = $this->lockMerchantQuota($bestMerchant['listing_id'], $amount);

        if (!$locked) {
            Log::error('锁定商户额度失败', ['listing_id' => $bestMerchant['listing_id']]);
            return null;
        }

        Log::info('撮合成功', [
            'merchant_id' => $bestMerchant['merchant_id'],
            'score' => $bestMerchant['score']
        ]);

        return [
            'merchant_id' => $bestMerchant['merchant_id'],
            'listing_id' => $bestMerchant['listing_id'],
            'merchant_name' => $bestMerchant['merchant_name'],
            'price' => $bestMerchant['price'],
            'payment_methods' => $bestMerchant['payment_methods'],
            'score' => $bestMerchant['score'],
        ];
    }

    /**
     * 筛选候选商户
     */
    private function filterCandidates(float $amount, string $type, array $paymentMethods)
    {
        $query = MerchantListing::query()
            ->join('merchants', 'merchant_listings.merchant_id', '=', 'merchants.id')
            ->where('merchant_listings.status', 'active') // 挂单状态启用
            ->where('merchant_listings.type', $type) // 方向匹配
            ->where('merchant_listings.min_amount', '<=', $amount) // 最小金额
            ->where('merchant_listings.max_amount', '>=', $amount) // 最大金额
            ->where('merchant_listings.available_amount', '>=', $amount) // 可用额度充足
            ->where('merchants.status', 'active') // 商户状态正常
            ->whereRaw('merchant_listings.daily_limit - merchant_listings.daily_used >= ?', [$amount]); // 日限额未超

        // 支付方式匹配
        if (!empty($paymentMethods)) {
            $query->where(function ($q) use ($paymentMethods) {
                foreach ($paymentMethods as $method) {
                    $q->orWhereJsonContains('merchant_listings.payment_methods', $method);
                }
            });
        }

        return $query->select([
            'merchant_listings.id as listing_id',
            'merchants.id as merchant_id',
            'merchants.name as merchant_name',
            'merchants.level as merchant_level',
            'merchants.success_rate',
            'merchants.avg_release_time',
            'merchant_listings.price',
            'merchant_listings.priority',
            'merchant_listings.payment_methods',
            'merchant_listings.available_amount',
        ])->get();
    }

    /**
     * 计算优先级分数
     */
    private function calculateScores($candidates)
    {
        return $candidates->map(function ($candidate) {
            $score = 0;

            // 商户等级权重 (0-40分)
            $levelScore = $candidate->merchant_level * 10;
            $score += min($levelScore, 40);

            // 成功率权重 (0-30分)
            $successScore = $candidate->success_rate * 30;
            $score += $successScore;

            // 平均放币时间权重 (0-20分)
            // 时间越短分数越高
            $timeScore = max(0, 20 - ($candidate->avg_release_time / 60));
            $score += $timeScore;

            // 挂单优先级权重 (0-10分)
            $priorityScore = $candidate->priority;
            $score += min($priorityScore, 10);

            $candidate->score = round($score, 2);
            return $candidate;
        })->sortByDesc('score');
    }

    /**
     * 锁定商户额度
     */
    private function lockMerchantQuota(int $listingId, float $amount): bool
    {
        try {
            return DB::transaction(function () use ($listingId, $amount) {
                $listing = MerchantListing::where('id', $listingId)
                    ->lockForUpdate()
                    ->first();

                if (!$listing || $listing->available_amount < $amount) {
                    return false;
                }

                // 减少可用额度
                $listing->available_amount -= $amount;
                $listing->daily_used += $amount;
                $listing->save();

                return true;
            });
        } catch (\Exception $e) {
            Log::error('锁定商户额度异常', [
                'listing_id' => $listingId,
                'amount' => $amount,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * 释放商户额度（订单取消时调用）
     */
    public function releaseMerchantQuota(int $listingId, float $amount): bool
    {
        try {
            return DB::transaction(function () use ($listingId, $amount) {
                $listing = MerchantListing::where('id', $listingId)
                    ->lockForUpdate()
                    ->first();

                if (!$listing) {
                    return false;
                }

                // 恢复可用额度
                $listing->available_amount += $amount;
                $listing->daily_used -= $amount;
                $listing->save();

                return true;
            });
        } catch (\Exception $e) {
            Log::error('释放商户额度异常', [
                'listing_id' => $listingId,
                'amount' => $amount,
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }
}
