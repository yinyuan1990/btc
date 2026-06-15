<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * 撮合引擎回调控制器
 */
class CallbackController extends Controller
{
    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * 撮合成功回调
     * POST /api/escrow/callback/match
     * 
     * 撮合引擎调用此接口通知订单匹配成功
     */
    public function matchCallback(Request $request): JsonResponse
    {
        $request->validate([
            'order_id' => 'required|integer',
            'match_order_id' => 'required|integer',
            'matched_at' => 'required|string',
        ]);

        try {
            Log::info('收到撮合回调', $request->all());

            $order = EscrowOrder::findOrFail($request->order_id);

            if ($order->status !== EscrowOrder::STATUS_PENDING) {
                return response()->json([
                    'code' => 1,
                    'message' => '订单状态不是待匹配',
                ], 400);
            }

            // 更新匹配信息
            $order->match_order_id = $request->match_order_id;
            $order->save();

            // 自动锁定订单（调用合约）
            $this->orderService->lockOrder($order->id);

            Log::info('订单自动锁定成功', [
                'order_id' => $order->id,
                'match_order_id' => $request->match_order_id,
            ]);

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'order_id' => $order->id,
                    'status' => $order->status,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('撮合回调处理失败', [
                'error' => $e->getMessage(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 订单状态同步回调
     * POST /api/escrow/callback/status
     */
    public function statusCallback(Request $request): JsonResponse
    {
        $request->validate([
            'order_id' => 'required|integer',
            'status' => 'required|string',
        ]);

        try {
            $order = EscrowOrder::findOrFail($request->order_id);

            Log::info('收到状态同步回调', [
                'order_id' => $order->id,
                'old_status' => $order->status,
                'new_status' => $request->status,
            ]);

            return response()->json([
                'code' => 0,
                'message' => 'success',
            ]);
        } catch (\Exception $e) {
            Log::error('状态同步回调失败', [
                'error' => $e->getMessage(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
