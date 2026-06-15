<?php

namespace App\Services\Escrow;

use App\Models\Escrow\EscrowOrder;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * 撮合引擎对接服务 - 与 Rust luminengine 通信
 */
class LuminEngineService
{
    protected Client $client;
    protected string $engineUrl;
    protected int $timeout;

    public function __construct()
    {
        $this->engineUrl = config('escrow.lumin_engine_url', 'http://localhost:8080');
        $this->timeout = config('escrow.lumin_engine_timeout', 10);
        $this->client = new Client([
            'timeout' => $this->timeout,
            'base_uri' => $this->engineUrl,
        ]);
    }

    /**
     * 提交订单到撮合引擎
     */
    public function submitOrder(EscrowOrder $order): bool
    {
        try {
            $response = $this->client->post('/api/order/submit', [
                'json' => [
                    'order_id' => $order->id,
                    'user_id' => (string) $order->member_id,
                    'order_type' => $order->order_type === EscrowOrder::TYPE_BUY ? 'Buy' : 'Sell',
                    'amount' => (float) $order->usdt_amount,
                    'price' => (float) $order->price,
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);
            
            Log::info('LuminEngine: Order submitted', [
                'order_id' => $order->id,
                'result' => $result,
            ]);

            return $result['success'] ?? false;
        } catch (\Exception $e) {
            Log::error('LuminEngine: Submit order failed', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * 取消撮合引擎中的订单
     */
    public function cancelOrder(int $orderId): bool
    {
        try {
            $response = $this->client->post('/api/order/cancel', [
                'json' => ['order_id' => $orderId],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);
            
            Log::info('LuminEngine: Order cancelled', [
                'order_id' => $orderId,
                'result' => $result,
            ]);

            return $result['success'] ?? false;
        } catch (\Exception $e) {
            Log::error('LuminEngine: Cancel order failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * 获取撮合结果
     */
    public function getMatchResult(int $orderId): ?array
    {
        try {
            $response = $this->client->get('/api/order/match-result', [
                'query' => ['order_id' => $orderId],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);
            
            if (!empty($result['match_order_id'])) {
                return [
                    'match_order_id' => $result['match_order_id'],
                    'matched_at' => $result['matched_at'] ?? now()->toIso8601String(),
                ];
            }

            return null;
        } catch (\Exception $e) {
            Log::error('LuminEngine: Get match result failed', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * 同步订单状态到撮合引擎
     */
    public function syncOrderStatus(int $orderId, string $status): bool
    {
        try {
            $response = $this->client->post('/api/order/sync-status', [
                'json' => [
                    'order_id' => $orderId,
                    'status' => $status,
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);
            return $result['success'] ?? false;
        } catch (\Exception $e) {
            Log::error('LuminEngine: Sync status failed', [
                'order_id' => $orderId,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * 获取订单簿深度
     */
    public function getOrderBook(): array
    {
        try {
            $response = $this->client->get('/api/orderbook');
            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error('LuminEngine: Get orderbook failed', [
                'error' => $e->getMessage(),
            ]);
            return ['bids' => [], 'asks' => []];
        }
    }

    /**
     * 检查撮合引擎健康状态
     */
    public function healthCheck(): bool
    {
        try {
            $response = $this->client->get('/health');
            return $response->getStatusCode() === 200;
        } catch (\Exception $e) {
            return false;
        }
    }
}
