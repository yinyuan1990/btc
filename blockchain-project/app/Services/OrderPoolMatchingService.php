<?php

namespace App\Services;

use App\Models\Order;
use App\Models\MerchantListing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 订单池撮合服务
 * 基于Luminengine订单簿引擎
 */
class OrderPoolMatchingService
{
    private MatchingEngineService $matchingEngine;

    public function __construct(MatchingEngineService $matchingEngine)
    {
        $this->matchingEngine = $matchingEngine;
    }

    /**
     * 承兑商挂单
     * 
     * @param int $merchantId 承兑商ID
     * @param string $type Buy|Sell (Buy=买USDT, Sell=卖USDT)
     * @param float $price 价格
     * @param float $amount 数量
     * @param array $paymentMethods 支付方式
     * @return array
     */
    public function createMerchantListing(
        int $merchantId,
        string $type,
        float $price,
        float $amount,
        array $paymentMethods = []
    ): array {
        try {
            DB::beginTransaction();

            // 1. 创建挂单记录
            $listing = MerchantListing::create([
                'merchant_id' => $merchantId,
                'type' => $type,
                'price' => $price,
                'amount' => $amount,
                'available_amount' => $amount,
                'payment_methods' => $paymentMethods,
                'status' => 'active',
            ]);

            // 2. 提交到撮合引擎
            $result = $this->matchingEngine->submitOrder(
                $listing->id,
                "merchant_{$merchantId}",
                $type,
                $price,
                $amount
            );

            if (!$result['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => '提交到撮合引擎失败: ' . $result['error']
                ];
            }

            DB::commit();

            Log::info('承兑商挂单成功', [
                'listing_id' => $listing->id,
                'merchant_id' => $merchantId,
                'type' => $type,
                'price' => $price,
                'amount' => $amount
            ]);

            return [
                'success' => true,
                'data' => [
                    'listing_id' => $listing->id,
                    'engine_status' => $result['data']['status'] ?? 'unknown'
                ]
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('承兑商挂单失败', [
                'merchant_id' => $merchantId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 用户发起交易请求（匹配承兑商挂单）
     * 
     * @param int $userId 用户ID
     * @param string $type Buy|Sell (用户视角：Buy=买USDT, Sell=卖USDT)
     * @param float $amount 金额
     * @param array $paymentMethods 支付方式偏好
     * @return array
     */
    public function matchUserOrder(
        int $userId,
        string $type,
        float $amount,
        array $paymentMethods = []
    ): array {
        try {
            // 1. 获取订单簿深度，找到最优价格
            $orderbook = $this->matchingEngine->getOrderbook(10);

            if (!$orderbook['success']) {
                return [
                    'success' => false,
                    'error' => '获取订单簿失败'
                ];
            }

            // 2. 根据用户类型选择对手盘
            // 用户买USDT -> 匹配承兑商卖单(asks)
            // 用户卖USDT -> 匹配承兑商买单(bids)
            $targetOrders = $type === 'Buy' 
                ? $orderbook['data']['asks'] 
                : $orderbook['data']['bids'];

            if (empty($targetOrders)) {
                return [
                    'success' => false,
                    'error' => '暂无可匹配的承兑商'
                ];
            }

            // 3. 选择最优价格（价格优先）
            $bestOrder = $targetOrders[0];
            $price = $bestOrder['price'];

            // 4. 提交用户订单到撮合引擎
            DB::beginTransaction();

            $order = Order::create([
                'user_id' => $userId,
                'type' => $type,
                'price' => $price,
                'amount' => $amount,
                'status' => 'pending',
                'payment_methods' => $paymentMethods,
            ]);

            // 提交到撮合引擎（用户订单方向与承兑商相反）
            $engineType = $type === 'Buy' ? 'Buy' : 'Sell';
            $result = $this->matchingEngine->submitOrder(
                $order->id,
                "user_{$userId}",
                $engineType,
                $price,
                $amount
            );

            if (!$result['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => '提交订单失败: ' . $result['error']
                ];
            }

            // 5. 等待撮合结果（异步或轮询）
            sleep(1); // 给撮合引擎一点时间

            $matchResult = $this->matchingEngine->getMatchResult($order->id);

            if ($matchResult['success'] && $matchResult['data']['match_order_id']) {
                // 撮合成功
                $merchantListingId = $matchResult['data']['match_order_id'];
                
                $order->update([
                    'status' => 'matched',
                    'merchant_listing_id' => $merchantListingId,
                    'matched_at' => now(),
                ]);

                // 更新承兑商挂单状态
                $this->updateListingAfterMatch($merchantListingId, $amount);

                DB::commit();

                Log::info('订单撮合成功', [
                    'order_id' => $order->id,
                    'merchant_listing_id' => $merchantListingId,
                    'price' => $price,
                    'amount' => $amount
                ]);

                return [
                    'success' => true,
                    'data' => [
                        'order_id' => $order->id,
                        'merchant_listing_id' => $merchantListingId,
                        'price' => $price,
                        'amount' => $amount,
                        'status' => 'matched'
                    ]
                ];
            } else {
                // 未立即撮合，进入待撮合状态
                DB::commit();

                return [
                    'success' => true,
                    'data' => [
                        'order_id' => $order->id,
                        'status' => 'pending',
                        'message' => '订单已提交，等待撮合'
                    ]
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('用户订单匹配失败', [
                'user_id' => $userId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 更新承兑商挂单状态（撮合后）
     */
    private function updateListingAfterMatch(int $listingId, float $matchedAmount)
    {
        $listing = MerchantListing::find($listingId);
        if ($listing) {
            $listing->available_amount -= $matchedAmount;
            $listing->matched_amount += $matchedAmount;
            
            if ($listing->available_amount <= 0) {
                $listing->status = 'completed';
            }
            
            $listing->save();
        }
    }

    /**
     * 取消挂单
     */
    public function cancelListing(int $listingId): array
    {
        try {
            DB::beginTransaction();

            $listing = MerchantListing::find($listingId);
            if (!$listing) {
                return [
                    'success' => false,
                    'error' => '挂单不存在'
                ];
            }

            // 从撮合引擎取消
            $result = $this->matchingEngine->cancelOrder($listingId);

            if (!$result['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => '从撮合引擎取消失败: ' . $result['error']
                ];
            }

            // 更新数据库状态
            $listing->update(['status' => 'cancelled']);

            DB::commit();

            return [
                'success' => true,
                'message' => '挂单已取消'
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('取消挂单失败', [
                'listing_id' => $listingId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 同步订单状态（定时任务调用）
     */
    public function syncOrderStatus(int $orderId): array
    {
        try {
            $order = Order::find($orderId);
            if (!$order) {
                return [
                    'success' => false,
                    'error' => '订单不存在'
                ];
            }

            // 从撮合引擎查询状态
            $result = $this->matchingEngine->getOrder($orderId);

            if (!$result['success']) {
                return [
                    'success' => false,
                    'error' => '查询撮合引擎失败'
                ];
            }

            $engineStatus = $result['data']['status'];
            $filled = $result['data']['filled'];
            $remaining = $result['data']['remaining'];

            // 更新订单状态
            if ($engineStatus === 'Filled') {
                $order->update([
                    'status' => 'completed',
                    'filled_amount' => $filled,
                    'completed_at' => now()
                ]);
            } elseif ($engineStatus === 'Partial') {
                $order->update([
                    'status' => 'partial',
                    'filled_amount' => $filled,
                    'remaining_amount' => $remaining
                ]);
            } elseif ($engineStatus === 'Cancelled') {
                $order->update(['status' => 'cancelled']);
            }

            return [
                'success' => true,
                'data' => [
                    'order_id' => $orderId,
                    'status' => $order->status,
                    'filled_amount' => $filled
                ]
            ];
        } catch (\Exception $e) {
            Log::error('同步订单状态失败', [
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
     * 超时处理（定时任务调用）
     */
    public function handleTimeout(int $orderId, int $timeoutMinutes = 30): array
    {
        try {
            $order = Order::find($orderId);
            if (!$order) {
                return [
                    'success' => false,
                    'error' => '订单不存在'
                ];
            }

            // 检查是否超时
            $createdAt = $order->created_at;
            $now = now();
            $diffMinutes = $createdAt->diffInMinutes($now);

            if ($diffMinutes < $timeoutMinutes) {
                return [
                    'success' => true,
                    'message' => '订单未超时'
                ];
            }

            // 超时处理
            if (in_array($order->status, ['pending', 'partial'])) {
                DB::beginTransaction();

                // 从撮合引擎取消
                $this->matchingEngine->cancelOrder($orderId);

                // 更新订单状态
                $order->update([
                    'status' => 'timeout',
                    'timeout_at' => now()
                ]);

                // 如果有部分成交，释放剩余额度
                if ($order->remaining_amount > 0 && $order->merchant_listing_id) {
                    $this->updateListingAfterMatch(
                        $order->merchant_listing_id,
                        -$order->remaining_amount // 负数表示释放
                    );
                }

                DB::commit();

                Log::info('订单超时处理', [
                    'order_id' => $orderId,
                    'timeout_minutes' => $diffMinutes
                ]);

                return [
                    'success' => true,
                    'message' => '订单已超时取消'
                ];
            }

            return [
                'success' => true,
                'message' => '订单状态不需要超时处理'
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('订单超时处理失败', [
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
     * 获取订单簿深度（供前端展示）
     */
    public function getOrderbookDepth(int $levels = 10): array
    {
        return $this->matchingEngine->getOrderbook($levels);
    }
}
