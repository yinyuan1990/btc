<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * 撮合引擎服务
 * 与Luminengine撮合引擎通信
 */
class MatchingEngineService
{
    private string $baseUrl;
    private int $timeout;
    private Client $client;

    public function __construct()
    {
        $this->baseUrl = config('services.matching_engine.url', 'http://localhost:8080');
        $this->timeout = config('services.matching_engine.timeout', 10);
        $this->client = new Client([
            'timeout' => $this->timeout,
            'http_errors' => false
        ]);
    }

    /**
     * 健康检查
     */
    public function healthCheck(): array
    {
        try {
            $response = $this->client->get("{$this->baseUrl}/health");

            if ($response->getStatusCode() === 200) {
                return [
                    'success' => true,
                    'data' => json_decode($response->getBody(), true)
                ];
            }

            return [
                'success' => false,
                'error' => 'Health check failed'
            ];
        } catch (\Exception $e) {
            Log::error('Matching engine health check failed', [
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 提交订单到撮合引擎
     */
    public function submitOrder(int $orderId, string $userId, string $orderType, float $price, float $amount): array
    {
        try {
            $response = $this->client->post("{$this->baseUrl}/api/order/submit", [
                'json' => [
                    'order_id' => $orderId,
                    'user_id' => $userId,
                    'order_type' => $orderType, // "Buy" or "Sell"
                    'price' => $price,
                    'amount' => $amount
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $data = json_decode($response->getBody(), true);
                return [
                    'success' => $data['success'] ?? false,
                    'data' => $data['data'] ?? null,
                    'error' => $data['error'] ?? null
                ];
            }

            return [
                'success' => false,
                'error' => "HTTP {$response->getStatusCode()}: {$response->getBody()}"
            ];
        } catch (\Exception $e) {
            Log::error('Submit order to matching engine failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 取消订单
     */
    public function cancelOrder(int $orderId): array
    {
        try {
            $response = $this->client->post("{$this->baseUrl}/api/order/cancel", [
                'json' => [
                    'order_id' => $orderId
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $data = json_decode($response->getBody(), true);
                return [
                    'success' => $data['success'] ?? false,
                    'data' => $data['data'] ?? null,
                    'error' => $data['error'] ?? null
                ];
            }

            return [
                'success' => false,
                'error' => "HTTP {$response->getStatusCode()}: {$response->getBody()}"
            ];
        } catch (\Exception $e) {
            Log::error('Cancel order in matching engine failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 查询订单状态
     */
    public function getOrder(int $orderId): array
    {
        try {
            $response = $this->client->get("{$this->baseUrl}/api/order/{$orderId}");

            if ($response->getStatusCode() === 200) {
                $data = json_decode($response->getBody(), true);
                return [
                    'success' => $data['success'] ?? false,
                    'data' => $data['data'] ?? null,
                    'error' => $data['error'] ?? null
                ];
            }

            return [
                'success' => false,
                'error' => "HTTP {$response->getStatusCode()}: {$response->getBody()}"
            ];
        } catch (\Exception $e) {
            Log::error('Get order from matching engine failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 查询撮合结果
     */
    public function getMatchResult(int $orderId): array
    {
        try {
            $response = $this->client->get("{$this->baseUrl}/api/order/match-result", [
                'query' => [
                    'order_id' => $orderId
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $data = json_decode($response->getBody(), true);
                return [
                    'success' => $data['success'] ?? false,
                    'data' => $data['data'] ?? null,
                    'error' => $data['error'] ?? null
                ];
            }

            return [
                'success' => false,
                'error' => "HTTP {$response->getStatusCode()}: {$response->getBody()}"
            ];
        } catch (\Exception $e) {
            Log::error('Get match result from matching engine failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 获取订单簿深度
     */
    public function getOrderbook(int $levels = 10): array
    {
        try {
            $response = $this->client->get("{$this->baseUrl}/api/orderbook", [
                'query' => [
                    'levels' => $levels
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $data = json_decode($response->getBody(), true);
                return [
                    'success' => $data['success'] ?? false,
                    'data' => $data['data'] ?? null,
                    'error' => $data['error'] ?? null
                ];
            }

            return [
                'success' => false,
                'error' => "HTTP {$response->getStatusCode()}: {$response->getBody()}"
            ];
        } catch (\Exception $e) {
            Log::error('Get orderbook from matching engine failed', [
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 同步订单状态到撮合引擎
     */
    public function syncStatus(int $orderId, string $status): array
    {
        try {
            $response = $this->client->post("{$this->baseUrl}/api/order/sync-status", [
                'json' => [
                    'order_id' => $orderId,
                    'status' => $status // "completed" or "cancelled"
                ]
            ]);

            if ($response->getStatusCode() === 200) {
                $data = json_decode($response->getBody(), true);
                return [
                    'success' => $data['success'] ?? false,
                    'data' => $data['data'] ?? null,
                    'error' => $data['error'] ?? null
                ];
            }

            return [
                'success' => false,
                'error' => "HTTP {$response->getStatusCode()}: {$response->getBody()}"
            ];
        } catch (\Exception $e) {
            Log::error('Sync order status to matching engine failed', [
                'order_id' => $orderId,
                'status' => $status,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}
