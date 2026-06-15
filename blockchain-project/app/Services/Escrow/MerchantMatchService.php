<?php

namespace App\Services\Escrow;

use App\Models\OtcMerchant;
use Illuminate\Support\Facades\Log;

/**
 * 承兑商匹配服务
 * 
 * 问题3解决：C2C交易不设交易大厅，不选择承兑商，只根据条件（金额、收款方式、队列）进行撮合
 */
class MerchantMatchService
{
    /**
     * 匹配承兑商
     * 
     * @param string $type 订单类型：buy/sell
     * @param string $amount USDT金额
     * @param string $cnyAmount CNY金额
     * @param string $payType 收款方式：bank/alipay/wechat
     * @return OtcMerchant|null
     */
    public function matchMerchant(string $type, string $amount, string $cnyAmount, string $payType): ?OtcMerchant
    {
        Log::info('开始匹配承兑商', [
            'type' => $type,
            'amount' => $amount,
            'cny_amount' => $cnyAmount,
            'pay_type' => $payType,
        ]);

        // 查询符合条件的承兑商
        $query = OtcMerchant::where('status', 'active')
            ->where('global_switch', true) // 全局开关开启
            ->where('balance', '>=', $cnyAmount); // 余额充足（保证金）

        // 问题5：承兑商在委托出售/购买时，须要选择收款方式
        // 按收款方式筛选
        $query->whereHas('paymentMethods', function($q) use ($payType) {
            $q->where('type', $payType)
              ->where('is_enabled', true);
        });

        // 按金额范围筛选
        $query->where(function($q) use ($amount) {
            $q->where('min_amount', '<=', $amount)
              ->where('max_amount', '>=', $amount);
        });

        // 问题3：排序规则（队列）
        // 1. 最后接单时间（排队顺序）- 越早的越优先
        // 2. 总订单数（公平分配）- 订单少的优先
        // 3. 成功率（优先匹配信誉好的）- 成功率高的优先
        $merchant = $query->orderBy('last_order_at', 'asc')
            ->orderBy('total_orders', 'asc')
            ->orderBy('success_rate', 'desc')
            ->first();

        if ($merchant) {
            Log::info('匹配到承兑商', [
                'merchant_id' => $merchant->id,
                'merchant_name' => $merchant->name,
            ]);

            // 更新最后接单时间
            $merchant->last_order_at = now();
            $merchant->total_orders = $merchant->total_orders + 1;
            $merchant->save();
        } else {
            Log::warning('未匹配到承兑商', [
                'type' => $type,
                'amount' => $amount,
                'pay_type' => $payType,
            ]);
        }

        return $merchant;
    }

    /**
     * 检查承兑商是否可用
     */
    public function isMerchantAvailable(OtcMerchant $merchant, string $amount, string $payType): bool
    {
        // 检查全局开关
        if (!$merchant->global_switch) {
            return false;
        }

        // 检查状态
        if ($merchant->status !== 'active') {
            return false;
        }

        // 检查保证金余额
        if ($merchant->balance < $amount) {
            return false;
        }

        // 检查收款方式
        $hasPaymentMethod = $merchant->paymentMethods()
            ->where('type', $payType)
            ->where('is_enabled', true)
            ->exists();

        if (!$hasPaymentMethod) {
            return false;
        }

        // 检查金额范围
        if ($amount < $merchant->min_amount || $amount > $merchant->max_amount) {
            return false;
        }

        return true;
    }
}
