<?php

namespace App\Http\Middleware;

use App\Models\Escrow\EscrowOrder;
use Closure;
use Illuminate\Http\Request;

class EscrowOrderAccess
{
    /**
     * 验证用户是否有权访问订单
     */
    public function handle(Request $request, Closure $next)
    {
        $orderId = $request->route('id') ?? $request->route('orderId');
        
        if (!$orderId) {
            return $next($request);
        }

        $userId = auth()->id();
        $order = EscrowOrder::find($orderId);

        if (!$order) {
            return response()->json([
                'code' => 404,
                'message' => '订单不存在',
            ], 404);
        }

        if (!$order->canAccessBy($userId)) {
            return response()->json([
                'code' => 403,
                'message' => '无权访问此订单',
            ], 403);
        }

        // 将订单注入请求
        $request->merge(['escrow_order' => $order]);

        return $next($request);
    }
}
