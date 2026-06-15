<?php

namespace App\Services\Escrow;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AutoRateService
{
    const CACHE_KEY = 'auto_rate_usdt_cny';
    const SETTING_KEY = 'auto_rate_setting';
    const CACHE_TTL = 120;

    protected $client;

    public function __construct()
    {
        $this->client = new Client([
            'timeout' => 8,
            'connect_timeout' => 5,
            'verify' => false,
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                'Accept' => 'application/json',
            ],
        ]);
    }

    /**
     * 从交易所获取 USDT/CNY 实时汇率
     */
    public function fetchRate(string $platform = 'okx')
    {
        try {
            if ($platform === 'binance') {
                return $this->fetchFromBinance();
            }
            return $this->fetchFromOkx();
        } catch (\Exception $e) {
            Log::error("自动汇率拉取失败[{$platform}]: " . $e->getMessage());
            return null;
        }
    }

    /**
     * OKX C2C 参考价
     */
    private function fetchFromOkx()
    {
        try {
            $params = http_build_query([
                'quoteCurrency' => 'CNY',
                'baseCurrency' => 'USDT',
                'side' => 'buy',
                'paymentMethod' => 'all',
                'userType' => 'all',
                'showTrade' => 'false',
                'showFollow' => 'false',
                'showAlreadyTraded' => 'false',
                'isAbleFilter' => 'false',
                'receivingAds' => 'false',
                'urlId' => 0,
            ]);

            $response = $this->client->get("https://www.okx.com/v3/c2c/tradingOrders/books?{$params}");
            $body = json_decode($response->getBody()->getContents(), true);

            $items = $body['data']['buy'] ?? [];
            if (!empty($items)) {
                $prices = [];
                $count = 0;
                foreach ($items as $item) {
                    if ($count >= 5) break;
                    $p = (float)($item['price'] ?? 0);
                    if ($p > 0) {
                        $prices[] = $p;
                        $count++;
                    }
                }
                if (!empty($prices)) {
                    return round(array_sum($prices) / count($prices), 4);
                }
            }
        } catch (\Exception $e) {
            Log::warning("OKX C2C拉取失败: " . $e->getMessage());
        }

        return $this->fetchFromOkxTicker();
    }

    /**
     * OKX Ticker API fallback
     */
    private function fetchFromOkxTicker()
    {
        try {
            $response = $this->client->get('https://www.okx.com/api/v5/market/ticker?instId=USDT-CNY');
            $body = json_decode($response->getBody()->getContents(), true);
            $last = $body['data'][0]['last'] ?? null;
            if ($last) return round((float)$last, 4);
        } catch (\Exception $e) {
            Log::warning("OKX Ticker拉取失败: " . $e->getMessage());
        }

        try {
            $response = $this->client->get('https://www.okx.com/api/v5/market/index-tickers?instId=USDT-CNY');
            $body = json_decode($response->getBody()->getContents(), true);
            $last = $body['data'][0]['idxPx'] ?? null;
            if ($last) return round((float)$last, 4);
        } catch (\Exception $e) {
            Log::warning("OKX Index拉取失败: " . $e->getMessage());
        }

        return null;
    }

    /**
     * 币安 C2C 参考价
     */
    private function fetchFromBinance()
    {
        try {
            $response = $this->client->post('https://p2p.binance.com/bapi/c2c/v2/friendly/c2c/adv/search', [
                'json' => [
                    'fiat' => 'CNY',
                    'page' => 1,
                    'rows' => 5,
                    'tradeType' => 'BUY',
                    'asset' => 'USDT',
                    'countries' => [],
                    'proMerchantAds' => false,
                    'shieldMerchantAds' => false,
                    'publisherType' => null,
                    'payTypes' => [],
                ],
            ]);

            $body = json_decode($response->getBody()->getContents(), true);
            $items = $body['data'] ?? [];

            if (empty($items)) return null;

            $prices = [];
            foreach ($items as $item) {
                $p = (float)($item['adv']['price'] ?? 0);
                if ($p > 0) $prices[] = $p;
            }

            if (empty($prices)) return null;

            return round(array_sum($prices) / count($prices), 4);
        } catch (\Exception $e) {
            Log::warning("Binance P2P拉取失败: " . $e->getMessage());
            return null;
        }
    }

    /**
     * 获取自动汇率设置
     */
    public function getSetting()
    {
        $raw = Cache::get(self::SETTING_KEY);
        if ($raw && is_array($raw)) return $raw;

        return [
            'enabled' => false,
            'platform' => 'okx',
            'last_rate' => null,
            'last_fetch_at' => null,
        ];
    }

    /**
     * 保存自动汇率设置
     */
    public function saveSetting($enabled, $platform = 'okx')
    {
        $setting = $this->getSetting();
        $setting['enabled'] = (bool)$enabled;
        $setting['platform'] = $platform;
        Cache::forever(self::SETTING_KEY, $setting);

        if ($enabled) {
            try {
                $rate = $this->fetchAndUpdate($platform);
                if ($rate) {
                    $setting['last_rate'] = $rate;
                    $setting['last_fetch_at'] = now()->toDateTimeString();
                    Cache::forever(self::SETTING_KEY, $setting);
                }
            } catch (\Exception $e) {
                Log::warning("自动汇率首次拉取失败: " . $e->getMessage());
            }
        }

        return $setting;
    }

    /**
     * 拉取并更新基础汇率
     */
    public function fetchAndUpdate($platform = null)
    {
        $setting = $this->getSetting();
        $platform = $platform ?: ($setting['platform'] ?? 'okx');

        $rate = $this->fetchRate($platform);
        if (!$rate || $rate <= 0) return null;

        Cache::put(self::CACHE_KEY, $rate, self::CACHE_TTL);

        $setting['last_rate'] = $rate;
        $setting['last_fetch_at'] = now()->toDateTimeString();
        Cache::forever(self::SETTING_KEY, $setting);

        Log::info("自动汇率更新: {$platform} -> {$rate}");

        return $rate;
    }

    /**
     * 获取缓存的自动汇率
     */
    public function getCachedRate()
    {
        return Cache::get(self::CACHE_KEY);
    }
}
