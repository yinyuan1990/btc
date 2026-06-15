<?php

namespace App\Services;

use App\Models\SystemConfig;
use Illuminate\Support\Facades\Cache;

/**
 * 配置服务 - 统一读取系统配置
 */
class ConfigService
{
    const CACHE_TTL = 300; // 5分钟缓存

    /**
     * 获取保证金配置
     */
    public function getDepositConfig(): array
    {
        return $this->getConfig('deposit', [
            'min_deposit' => 1000,           // 最低保证金金额（USDT）
            'freeze_ratio' => 10,            // 每笔订单冻结比例（%）
            'min_freeze' => 100,             // 最低冻结金额（USDT）
            'refund_days' => 2,              // 退还申请审核时间（天）
            'refund_fee' => 10,              // 退还手续费（%）
            'auto_offline' => false,         // 保证金不足自动下架广告
            'forbid_order' => false,         // 保证金不足禁止接单
        ]);
    }

    /**
     * 获取汇率配置
     */
    public function getRateConfig(): array
    {
        return $this->getConfig('rate', [
            'api_url' => '',                 // 汇率API地址
            'api_key' => '',                 // API密钥
            'update_interval' => 60,         // 更新间隔（秒）
            'manual_rate' => 7.2,            // 手动汇率
            'rate_markup' => 0.5,            // 汇率上浮比例（%）
        ]);
    }

    /**
     * 获取订单配置
     */
    public function getOrderConfig(): array
    {
        return $this->getConfig('order', [
            'min_amount' => 10,              // 最小订单金额（USDT）
            'max_amount' => 50000,           // 最大订单金额（USDT）
            'timeout' => 30,                 // 付款超时时间（分钟）— 前端倒计时展示
            'auto_cancel_timeout' => 30,     // 待付款超时自动取消（分钟）— 状态1→取消
            'paid_timeout' => 120,           // 已付款超时自动转仲裁（分钟）— 状态2→仲裁
            // 超时风控
            'timeout_risk_threshold' => 3,   // 超时次数阈值
            'timeout_risk_window_hours' => 24, // 统计窗口（小时）
            'timeout_risk_freeze_hours' => 24, // 触发后冻结交易（小时）
        ]);
    }

    /**
     * 获取手续费配置
     */
    public function getFeeConfig(): array
    {
        return $this->getConfig('fee', [
            'buy_fee_rate' => 0.1,           // 买入手续费率（%）
            'sell_fee_rate' => 0.1,          // 卖出手续费率（%）
            'withdraw_fee_rate' => 0.2,      // 提现手续费率（%）
            'min_withdraw_fee' => 1,         // 最低提现手续费（USDT）
        ]);
    }

    /**
     * 获取分润配置（旧版地址模式）
     */
    public function getProfitConfig(): array
    {
        return $this->getConfig('profit', [
            'addresses' => [],
            'rates' => [],
        ]);
    }

    /**
     * 获取利润分配配置（新版三方模式）
     * 买U利润分三方：承兑商、上级代理、平台
     * 卖U利润分两方：承兑商、平台
     */
    public function getProfitShareConfig(): array
    {
        return $this->getConfig('profit_share', [
            'buy_merchant_rate' => 50,              // 买U承兑商分润%
            'buy_general_agent_rate' => 4.5,        // 买U总代理分润%（OXPay私下结佣）
            'buy_agent_rate' => 3,                  // 买U上级代理分润%（须为承兑商）
            'buy_platform_rate' => 42.5,            // 买U平台分润%
            'sell_merchant_rate' => 30,             // 卖U承兑商分润%
            'sell_platform_rate' => 70,             // 卖U平台分润%
        ]);
    }

    /**
     * 获取客服配置
     */
    public function getCustomerServiceConfig(): array
    {
        return $this->getConfig('customer_service', [
            'chat_retention_days' => 90,      // 聊天记录保留天数
        ]);
    }

    /**
     * 获取配置（带缓存）
     */
    private function getConfig(string $key, array $default): array
    {
        $cacheKey = "system_config:{$key}";

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($key, $default) {
            try {
                $config = SystemConfig::where('key', $key)->first();
                
                if (!$config) {
                    return $default;
                }

                // $config->value 已经被模型 accessor 自动解码为数组，无需再 json_decode
                $value = $config->value;
                if (is_string($value)) {
                    $value = json_decode($value, true);
                }
                
                return array_merge($default, $value ?: []);
            } catch (\Exception $e) {
                \Log::warning("Failed to load config: {$key}", ['error' => $e->getMessage()]);
                return $default;
            }
        });
    }

    /**
     * 清除配置缓存
     */
    public function clearCache(string $key = null): void
    {
        if ($key) {
            Cache::forget("system_config:{$key}");
        } else {
            // 清除所有配置缓存
            $keys = ['deposit', 'rate', 'order', 'fee', 'profit', 'profit_share', 'customer_service'];
            foreach ($keys as $k) {
                Cache::forget("system_config:{$k}");
            }
        }
    }

    /**
     * 检查承兑商保证金是否充足
     */
    public function checkMerchantDeposit(string $depositAmount, string $orderAmount): array
    {
        $config = $this->getDepositConfig();
        
        // 计算需要冻结的保证金
        $freezeAmount = bcmul($orderAmount, bcdiv($config['freeze_ratio'], '100', 6), 6);
        
        // 不能低于最低冻结金额
        if (bccomp($freezeAmount, (string)$config['min_freeze'], 6) < 0) {
            $freezeAmount = (string)$config['min_freeze'];
        }

        // 检查保证金是否充足
        $isEnough = bccomp($depositAmount, $freezeAmount, 6) >= 0;

        return [
            'is_enough' => $isEnough,
            'deposit_amount' => $depositAmount,
            'freeze_amount' => $freezeAmount,
            'min_freeze' => (string)$config['min_freeze'],
            'freeze_ratio' => $config['freeze_ratio'],
        ];
    }

    /**
     * 计算手续费
     * @param string $amount 金额
     * @param string $type buy/sell/withdraw
     * @param float|null $overrideRate 实体级费率覆盖（承兑商/外汇平台单独设置的%），null=用全局
     */
    public function calculateFee(string $amount, string $type, $overrideRate = null): array
    {
        if ($overrideRate !== null) {
            $feeRate = (float) $overrideRate;
        } else {
            $config = $this->getFeeConfig();
            if ($type === 'buy') {
                $feeRate = $config['buy_fee_rate'];
            } elseif ($type === 'sell') {
                $feeRate = $config['sell_fee_rate'];
            } elseif ($type === 'withdraw') {
                $feeRate = $config['withdraw_fee_rate'];
            } else {
                $feeRate = 0;
            }
        }

        $fee = bcmul($amount, bcdiv((string)$feeRate, '100', 6), 6);

        if ($type === 'withdraw' && $overrideRate === null) {
            $config = $config ?? $this->getFeeConfig();
            if (bccomp($fee, (string)$config['min_withdraw_fee'], 6) < 0) {
                $fee = (string)$config['min_withdraw_fee'];
            }
        }

        return [
            'amount' => $amount,
            'fee_rate' => $feeRate,
            'fee' => $fee,
            'actual_amount' => bcsub($amount, $fee, 6),
        ];
    }

    /**
     * 解析订单应使用的费率（%），优先级：承兑商/外汇平台单独 > 全局默认
     * @return float|null 返回实体级费率，或 null（使用全局）
     */
    public function resolveEntityFeeRate(string $type, $merchantId = null, $forexPlatformId = null)
    {
        $field = ($type === 'buy') ? 'buy_fee_rate' : 'sell_fee_rate';

        if ($forexPlatformId) {
            $platform = \App\Models\ForexPlatform::find($forexPlatformId);
            if ($platform && $platform->$field !== null) {
                return (float) $platform->$field;
            }
        }

        if ($merchantId) {
            $merchant = \App\Models\Escrow\OtcMerchant::find($merchantId);
            if ($merchant && $merchant->$field !== null) {
                return (float) $merchant->$field;
            }
        }

        return null;
    }

    /**
     * 计算退还保证金手续费
     */
    public function calculateRefundFee(string $amount): array
    {
        $config = $this->getDepositConfig();
        
        $fee = bcmul($amount, bcdiv((string)$config['refund_fee'], '100', 6), 6);

        return [
            'amount' => $amount,
            'fee_rate' => $config['refund_fee'],
            'fee' => $fee,
            'actual_amount' => bcsub($amount, $fee, 6),
        ];
    }

    /**
     * 计算提现手续费（阶梯，若无配置则使用默认梯度）
     */
    public function calculateWithdrawLadderFee(string $amount): array
    {
        // 默认阶梯：
        // 0-1,000 => 0.5%
        // 1,000-5,000 => 0.4%
        // >=5,000 => 0.3%
        $default = [
            ['min' => 0, 'max' => 1000, 'rate' => 0.5],
            ['min' => 1000, 'max' => 5000, 'rate' => 0.4],
            ['min' => 5000, 'max' => null, 'rate' => 0.3],
        ];

        $ladder = $this->getConfig('withdraw_fee_ladder', [
            'ladder' => $default,
        ]);

        $rate = 0.5;
        foreach ($ladder['ladder'] as $item) {
            $min = (float)($item['min'] ?? 0);
            $max = $item['max'] === null ? null : (float)$item['max'];
            if ($max === null) {
                if ((float)$amount >= $min) {
                    $rate = (float)$item['rate'];
                    break;
                }
            } else {
                if ((float)$amount >= $min && (float)$amount < $max) {
                    $rate = (float)$item['rate'];
                    break;
                }
            }
        }

        $fee = bcmul($amount, bcdiv((string)$rate, '100', 6), 6);
        return [
            'amount' => $amount,
            'fee_rate' => $rate,
            'fee' => $fee,
            'actual_amount' => bcsub($amount, $fee, 6),
        ];
    }
}
