<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MatchingEngineService;
use Illuminate\Http\Request;

/**
 * 撮合引擎测试控制器
 */
class MatchingEngineTestController extends Controller
{
    private MatchingEngineService $matchingEngine;

    public function __construct(MatchingEngineService $matchingEngine)
    {
        $this->matchingEngine = $matchingEngine;
    }

    /**
     * 测试撮合引擎连接
     */
    public function testConnection()
    {
        $result = $this->matchingEngine->healthCheck();

        return response()->json([
            'code' => $result['success'] ? 200 : 500,
            'message' => $result['success'] ? 'Matching engine is healthy' : 'Matching engine connection failed',
            'data' => $result
        ]);
    }

    /**
     * 测试提交订单
     */
    public function testSubmitOrder(Request $request)
    {
        $orderId = $request->input('order_id', rand(10000, 99999));
        $userId = $request->input('user_id', 'test_user');
        $orderType = $request->input('order_type', 'Buy');
        $price = $request->input('price', 7.2);
        $amount = $request->input('amount', 100.0);

        $result = $this->matchingEngine->submitOrder(
            $orderId,
            $userId,
            $orderType,
            $price,
            $amount
        );

        return response()->json([
            'code' => $result['success'] ? 200 : 500,
            'message' => $result['success'] ? 'Order submitted successfully' : 'Failed to submit order',
            'data' => $result
        ]);
    }

    /**
     * 测试查询订单
     */
    public function testGetOrder($orderId)
    {
        $result = $this->matchingEngine->getOrder($orderId);

        return response()->json([
            'code' => $result['success'] ? 200 : 404,
            'message' => $result['success'] ? 'Order retrieved successfully' : 'Order not found',
            'data' => $result
        ]);
    }

    /**
     * 测试获取订单簿
     */
    public function testGetOrderbook(Request $request)
    {
        $levels = $request->input('levels', 10);
        $result = $this->matchingEngine->getOrderbook($levels);

        return response()->json([
            'code' => $result['success'] ? 200 : 500,
            'message' => $result['success'] ? 'Orderbook retrieved successfully' : 'Failed to get orderbook',
            'data' => $result
        ]);
    }
}
