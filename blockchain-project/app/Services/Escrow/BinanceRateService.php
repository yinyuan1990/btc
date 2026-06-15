<?php

namespace App\Services\Escrow;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * 币安汇率服务（备用方案）
 */
class BinanceRateService
{
    protected Client $client;
    protected float $floatRate;

    const CACHE_KEY = 'binance_usdt_cny_rate';
    const CACHE_TTL = 60;

    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => 'https://api.binance.com',
            'timeout' => 10,
        ]);

        $this->floatRate = config('escrow.okx.float_rate', 0.0005);
    }

    /**
     * 获取实时汇率
     */
    public function getRealTimeRate(): array
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return $this->fetchRateFromBinance();
        });
    }

    /**
     * 从币安抓取汇率
     */
    protected function fetchRateFromBinance(): array
    {
        try {
            // 币安公开API
            $response = $this->client->get('/api/v3/ticker/price', [
                'query' => [
                    'symbol' => 'USDTCNY',
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            if (isset($result['price'])) {
                $baseRate = (float) $result['price'];
                $finalRate = $baseRate * (1 + $this->floatRate);

                Log::info('币安汇率抓取成功', [
                    'base_rate' => $baseRate,
                    'final_rate' => $finalRate,
                ]);

                return [
                    'base_rate' => $baseRate,
                    'float_rate' => $this->floatRate,
                    'final_rate' => $finalRate,
                    'updated_at' => now()->toIso8601String(),
                ];
            }

            throw new \Exception('币安API返回数据格式错误');
        } catch (\Exception $e) {
            Log::error('币安汇率抓取失败', [
                'error' => $e->getMessage(),
            ]);

            return $this->getDefaultRate();
        }
    }

    /**
     * 获取默认汇率
     */
    protected function getDefaultRate(): array
    {
        $baseRate = 7.20;
        $finalRate = $baseRate * (1 + $this->floatRate);

        return [
            'base_rate' => $baseRate,
            'float_rate' => $this->floatRate,
            'final_rate' => $finalRate,
            'updated_at' => now()->toIso8601String(),
            'is_default' => true,
        ];
    }
}
