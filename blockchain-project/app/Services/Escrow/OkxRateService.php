<?php

namespace App\Services\Escrow;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\RateConfig;
use App\Services\Escrow\RateConfigService;

/**
 * OKX 汇率服务
 */
class OkxRateService
{
    protected Client $client;
    protected string $apiKey;
    protected string $apiSecret;
    protected string $passphrase;
    protected float $floatRate;

    const CACHE_KEY = 'okx_usdt_cny_rate';
    const CACHE_TTL = 60; // 缓存1分钟

    public function __construct()
    {
        $baseUri = config('escrow.okx.base_uri', 'https://www.okx.com');
        
        $this->client = new Client([
            'base_uri' => $baseUri,
            'timeout' => 10,
            'verify' => false, // 如果有SSL证书问题可以禁用验证
        ]);

        $this->apiKey = config('escrow.okx.api_key', '');
        $this->apiSecret = config('escrow.okx.api_secret', '');
        $this->passphrase = config('escrow.okx.passphrase', '');
        $this->floatRate = config('escrow.okx.float_rate', 0.0005); // 默认上浮0.05%
    }

    /**
     * 获取实时汇率（带缓存）
     */
    public function getRealTimeRate(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return $this->fetchRateFromOkx();
        });
    }

    /**
     * 从 OKX 抓取汇率并保存到数据库
     */
    protected function fetchRateFromOkx(): array
    {
        try {
            // 方式1：公开API（无需认证）
            $response = $this->client->get('/api/v5/market/ticker', [
                'query' => [
                    'instId' => 'USDT-CNY',
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            if (isset($result['code']) && $result['code'] === '0' && !empty($result['data'])) {
                $baseRate = (float) $result['data'][0]['last'];
                
                // 从数据库获取当前配置的上浮比例
                $currentConfig = RateConfig::getCurrentRate();
                $buyFloatRate = $currentConfig ? (float)$currentConfig->buy_float_rate : $this->floatRate;
                $sellFloatRate = $currentConfig ? (float)$currentConfig->sell_float_rate : $this->floatRate;
                
                // 如果配置不存在或需要更新，自动创建/更新配置
                if (!$currentConfig || abs($currentConfig->base_rate - $baseRate) > 0.01) {
                    $rateConfigService = app(RateConfigService::class);
                    $rateConfigService->saveRateConfig([
                        'base_rate' => $baseRate,
                        'buy_float_rate' => $buyFloatRate,
                        'sell_float_rate' => $sellFloatRate,
                        'effective_at' => now(),
                    ]);
                }

                $buyRate = $baseRate * (1 + $buyFloatRate);
                $sellRate = $baseRate * (1 - $sellFloatRate);

                Log::info('OKX汇率抓取成功', [
                    'base_rate' => $baseRate,
                    'buy_float_rate' => $buyFloatRate,
                    'sell_float_rate' => $sellFloatRate,
                    'buy_rate' => $buyRate,
                    'sell_rate' => $sellRate,
                ]);

                return [
                    'base_rate' => $baseRate,
                    'buy_float_rate' => $buyFloatRate,
                    'sell_float_rate' => $sellFloatRate,
                    'buy_rate' => $buyRate,
                    'sell_rate' => $sellRate,
                    'update_time' => now()->toIso8601String(),
                ];
            }

            throw new \Exception('OKX API 返回数据格式错误');
        } catch (\Exception $e) {
            Log::error('OKX汇率抓取失败', [
                'error' => $e->getMessage(),
            ]);

            // 返回默认汇率
            return $this->getDefaultRate();
        }
    }

    /**
     * 获取默认汇率（API失败时使用）
     */
    protected function getDefaultRate(): array
    {
        $baseRate = 7.20; // 默认基础汇率
        $finalRate = $baseRate * (1 + $this->floatRate);

        return [
            'base_rate' => $baseRate,
            'float_rate' => $this->floatRate,
            'final_rate' => $finalRate,
            'update_time' => now()->toIso8601String(),
            'is_default' => true,
        ];
    }

    /**
     * 强制刷新汇率
     */
    public function refreshRate(): array
    {
        Cache::forget(self::CACHE_KEY);
        return $this->getRealTimeRate();
    }

    /**
     * 设置上浮比例
     */
    public function setFloatRate(float $rate): void
    {
        $this->floatRate = $rate;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * 计算CNY金额
     */
    public function calculateCnyAmount(float $usdtAmount): float
    {
        $rate = $this->getRealTimeRate();
        return round($usdtAmount * $rate['final_rate'], 2);
    }

    /**
     * 计算USDT数量
     */
    public function calculateUsdtAmount(float $cnyAmount): float
    {
        $rate = $this->getRealTimeRate();
        return round($cnyAmount / $rate['final_rate'], 6);
    }
}
