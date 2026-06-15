<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * 汇率服务 - 获取和管理USDT-CNY汇率
 */
class RateService
{
    const CACHE_KEY = 'usdt_cny_rate';
    const CACHE_TTL = 10; // 10秒缓存（性能优化）

    protected ConfigService $configService;

    public function __construct(ConfigService $configService)
    {
        $this->configService = $configService;
    }

    /**
     * 获取当前汇率（带上浮）
     */
    public function getCurrentRate(): array
    {
        $config = $this->configService->getRateConfig();
        
        // 获取基础汇率
        $baseRate = $this->getBaseRate();
        
        // 应用上浮比例
        $markup = bcdiv((string)$config['rate_markup'], '100', 6);
        $markupAmount = bcmul($baseRate, $markup, 6);
        $finalRate = bcadd($baseRate, $markupAmount, 6);

        return [
            'base_rate' => $baseRate,
            'markup_percent' => $config['rate_markup'],
            'markup_amount' => $markupAmount,
            'final_rate' => $finalRate,
            'source' => $this->getRateSource(),
            'updated_at' => now()->toDateTimeString(),
        ];
    }

    /**
     * 获取基础汇率
     */
    public function getBaseRate(): string
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            $config = $this->configService->getRateConfig();

            // 如果配置了API，尝试从API获取
            if (!empty($config['api_url'])) {
                try {
                    $rate = $this->fetchFromApi($config['api_url'], $config['api_key']);
                    if ($rate) {
                        Log::info('Rate fetched from API', ['rate' => $rate]);
                        return $rate;
                    }
                } catch (\Exception $e) {
                    Log::warning('Failed to fetch rate from API', [
                        'error' => $e->getMessage(),
                        'api_url' => $config['api_url'],
                    ]);
                }
            }

            // 降级到手动汇率
            Log::info('Using manual rate', ['rate' => $config['manual_rate']]);
            return (string)$config['manual_rate'];
        });
    }

    /**
     * 从API获取汇率
     */
    protected function fetchFromApi(string $apiUrl, ?string $apiKey): ?string
    {
        $headers = [];
        if ($apiKey) {
            $headers['Authorization'] = 'Bearer ' . $apiKey;
        }

        $response = Http::timeout(10)
            ->withHeaders($headers)
            ->get($apiUrl);

        if (!$response->successful()) {
            throw new \Exception('API request failed: ' . $response->status());
        }

        $data = $response->json();

        // 尝试多种常见的API响应格式
        $rate = $this->extractRateFromResponse($data);

        if (!$rate) {
            throw new \Exception('Unable to extract rate from API response');
        }

        return $rate;
    }

    /**
     * 从API响应中提取汇率
     */
    protected function extractRateFromResponse(array $data): ?string
    {
        // 格式1: { "rate": 7.2 }
        if (isset($data['rate'])) {
            return (string)$data['rate'];
        }

        // 格式2: { "data": { "rate": 7.2 } }
        if (isset($data['data']['rate'])) {
            return (string)$data['data']['rate'];
        }

        // 格式3: { "USDT": { "CNY": 7.2 } }
        if (isset($data['USDT']['CNY'])) {
            return (string)$data['USDT']['CNY'];
        }

        // 格式4: { "quotes": { "USDTCNY": 7.2 } }
        if (isset($data['quotes']['USDTCNY'])) {
            return (string)$data['quotes']['USDTCNY'];
        }

        // 格式5: OKX格式 { "data": [{ "instId": "USDT-CNY", "last": "7.2" }] }
        if (isset($data['data'][0]['last'])) {
            return (string)$data['data'][0]['last'];
        }

        return null;
    }

    /**
     * 获取汇率来源
     */
    protected function getRateSource(): string
    {
        $config = $this->configService->getRateConfig();
        
        if (!empty($config['api_url'])) {
            return 'api';
        }

        return 'manual';
    }

    /**
     * 手动更新汇率（强制刷新）
     */
    public function forceUpdate(): array
    {
        Cache::forget(self::CACHE_KEY);
        return $this->getCurrentRate();
    }

    /**
     * 计算CNY金额
     */
    public function calculateCnyAmount(string $usdtAmount): string
    {
        $rate = $this->getCurrentRate();
        return bcmul($usdtAmount, $rate['final_rate'], 2);
    }

    /**
     * 计算USDT金额
     */
    public function calculateUsdtAmount(string $cnyAmount): string
    {
        $rate = $this->getCurrentRate();
        return bcdiv($cnyAmount, $rate['final_rate'], 6);
    }

    /**
     * 获取汇率历史（可扩展）
     */
    public function getRateHistory(int $days = 7): array
    {
        // TODO: 从数据库读取历史汇率
        // 需要创建 rate_history 表记录每次汇率变化
        return [];
    }
}
