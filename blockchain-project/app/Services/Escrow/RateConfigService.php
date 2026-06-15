<?php

namespace App\Services\Escrow;

use App\Models\RateConfig;
use App\Models\MerchantRateConfig;
use App\Services\Escrow\AutoRateService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 汇率配置服务（管理端配置）
 */
class RateConfigService
{
    const CACHE_KEY = 'rate_config_current';
    const CACHE_TTL = 60; // 缓存60秒

    /**
     * 获取当前汇率配置（带缓存）
     */
    public function getCurrentRate(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $config = RateConfig::getCurrentRate();

            if (!$config) {
                return $this->getDefaultRate();
            }

            $baseRate = (float) $config->base_rate;

            // 如果自动汇率开启，用自动汇率覆盖 base_rate
            $autoSetting = Cache::get(AutoRateService::SETTING_KEY);
            if ($autoSetting && ($autoSetting['enabled'] ?? false)) {
                $autoRate = Cache::get(AutoRateService::CACHE_KEY);
                if ($autoRate && $autoRate > 0) {
                    $baseRate = (float) $autoRate;
                }
            }

            $buyFloatRate = (float) $config->buy_float_rate;
            $sellFloatRate = (float) $config->sell_float_rate;
            $c2cBuyFloatRate = (float) ($config->c2c_buy_float_rate ?? $buyFloatRate);
            $c2cSellFloatRate = (float) ($config->c2c_sell_float_rate ?? $sellFloatRate);

            return [
                'base_rate' => $baseRate,
                'buy_float_rate' => $buyFloatRate,
                'sell_float_rate' => $sellFloatRate,
                'c2c_buy_float_rate' => $c2cBuyFloatRate,
                'c2c_sell_float_rate' => $c2cSellFloatRate,
                'buy_rate' => round($baseRate * (1 + $buyFloatRate), 4),
                'sell_rate' => round($baseRate * (1 - $sellFloatRate), 4),
                'c2c_buy_rate' => round($baseRate * (1 + $c2cBuyFloatRate), 4),
                'c2c_sell_rate' => round($baseRate * (1 - $c2cSellFloatRate), 4),
                'updated_at' => $config->updated_at->toDateTimeString(),
            ];
        });
    }

    /**
     * 获取汇率（支持承兑商专属汇率）
     */
    public function getRate($merchantId = null, $paymentMethod = null): array
    {
        $baseRate = $this->getCurrentRate();

        // 如果指定了承兑商，查找专属汇率
        if ($merchantId) {
            $merchantRate = MerchantRateConfig::getMerchantRate($merchantId, $paymentMethod);
            
            if ($merchantRate) {
                return [
                    'base_rate' => $baseRate['base_rate'],
                    'buy_rate' => (float) $merchantRate->buy_rate ?: $baseRate['buy_rate'],
                    'sell_rate' => (float) $merchantRate->sell_rate ?: $baseRate['sell_rate'],
                    'is_merchant_rate' => true,
                    'merchant_id' => $merchantId,
                    'payment_method' => $paymentMethod,
                    'updated_at' => $merchantRate->updated_at->toDateTimeString(),
                ];
            }
        }

        return array_merge($baseRate, [
            'is_merchant_rate' => false,
        ]);
    }

    /**
     * 保存汇率配置
     */
    public function saveRateConfig(array $data, $adminId = null): RateConfig
    {
        // 如果设置了生效时间且是未来时间，状态为待生效
        $status = RateConfig::STATUS_ACTIVE;
        if (isset($data['effective_at']) && strtotime($data['effective_at']) > time()) {
            $status = RateConfig::STATUS_PENDING;
        }

        // 如果是立即生效，将之前的配置设为失效
        if ($status === RateConfig::STATUS_ACTIVE) {
            RateConfig::where('status', RateConfig::STATUS_ACTIVE)
                ->update(['status' => RateConfig::STATUS_EXPIRED]);
        }

        $config = RateConfig::create([
            'base_rate' => $data['base_rate'],
            'buy_float_rate' => $data['buy_float_rate'] ?? 0.005,
            'sell_float_rate' => $data['sell_float_rate'] ?? 0.003,
            'c2c_buy_float_rate' => $data['c2c_buy_float_rate'] ?? ($data['buy_float_rate'] ?? 0.005),
            'c2c_sell_float_rate' => $data['c2c_sell_float_rate'] ?? ($data['sell_float_rate'] ?? 0.003),
            'effective_at' => $data['effective_at'] ?? now(),
            'status' => $status,
            'created_by' => $adminId,
        ]);

        // 清除缓存
        Cache::forget(self::CACHE_KEY);

        Log::info('汇率配置已保存', [
            'config_id' => $config->id,
            'base_rate' => $config->base_rate,
            'admin_id' => $adminId,
        ]);

        return $config;
    }

    /**
     * 保存承兑商专属汇率
     */
    public function saveMerchantRate(array $data): MerchantRateConfig
    {
        $config = MerchantRateConfig::updateOrCreate(
            [
                'merchant_id' => $data['merchant_id'],
                'payment_method' => $data['payment_method'] ?? null,
            ],
            [
                'buy_rate' => $data['buy_rate'] ?? null,
                'sell_rate' => $data['sell_rate'] ?? null,
                'status' => $data['status'] ?? MerchantRateConfig::STATUS_ENABLED,
            ]
        );

        Log::info('承兑商专属汇率已保存', [
            'merchant_id' => $config->merchant_id,
            'payment_method' => $config->payment_method,
        ]);

        return $config;
    }

    /**
     * 计算CNY金额
     */
    public function calculateCnyAmount(float $usdtAmount, $merchantId = null, $paymentMethod = null, $type = 'buy'): float
    {
        $rate = $this->getRate($merchantId, $paymentMethod);
        $finalRate = $type === 'buy' ? $rate['buy_rate'] : $rate['sell_rate'];
        
        return round($usdtAmount * $finalRate, 2);
    }

    /**
     * 计算USDT数量
     */
    public function calculateUsdtAmount(float $cnyAmount, $merchantId = null, $paymentMethod = null, $type = 'buy'): float
    {
        $rate = $this->getRate($merchantId, $paymentMethod);
        $finalRate = $type === 'buy' ? $rate['buy_rate'] : $rate['sell_rate'];
        
        return round($cnyAmount / $finalRate, 6);
    }

    /**
     * 获取默认汇率
     */
    protected function getDefaultRate(): array
    {
        return [
            'base_rate' => 7.29,
            'buy_float_rate' => 0.005,
            'sell_float_rate' => 0.003,
            'c2c_buy_float_rate' => 0.005,
            'c2c_sell_float_rate' => 0.003,
            'buy_rate' => 7.3265,
            'sell_rate' => 7.2713,
            'c2c_buy_rate' => 7.3265,
            'c2c_sell_rate' => 7.2713,
            'updated_at' => now()->toDateTimeString(),
            'is_default' => true,
        ];
    }

    /**
     * 强制刷新缓存
     */
    public function refreshCache(): array
    {
        Cache::forget(self::CACHE_KEY);
        return $this->getCurrentRate();
    }
}
