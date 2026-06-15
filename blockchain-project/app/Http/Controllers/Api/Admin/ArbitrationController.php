<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 运营后台 - 订单仲裁控制器
 */
class ArbitrationController extends Controller
{
    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        $this->middleware('auth:admin');
        $this->orderService = $orderService;
    }

    /**
     * 仲裁订单列表
     * GET /api/admin/arbitration/list?tab=pending|completed|cancelled|all
     */
    public function list(Request $request): JsonResponse
    {
        $tab = $request->input('tab', 'pending');
        $perPage = (int)$request->input('per_page', 20);

        $query = EscrowOrder::with(['member:user_id,username,phone', 'merchant.user:user_id,username,phone', 'proofs']);

        switch ($tab) {
            case 'completed':
                $query->where('is_arbitrated', true)
                      ->where('status', EscrowOrder::STATUS_COMPLETED);
                break;
            case 'cancelled':
                $query->where('is_arbitrated', true)
                      ->where('status', EscrowOrder::STATUS_CANCELLED);
                break;
            case 'all':
                $query->where(function ($q) {
                    $q->where('status', EscrowOrder::STATUS_ARBITRATING)
                      ->orWhere('is_arbitrated', true);
                });
                break;
            case 'pending':
            default:
                $query->where('status', EscrowOrder::STATUS_ARBITRATING);
                break;
        }

        $orders = $query->orderByDesc('updated_at')->paginate($perPage);

        return response()->json([
            'code' => 0,
            'data' => $orders,
        ]);
    }

    /**
     * 仲裁订单详情
     * GET /api/admin/arbitration/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $order = EscrowOrder::where('id', $id)
            ->where(function ($q) {
                $q->where('status', EscrowOrder::STATUS_ARBITRATING)
                  ->orWhere('is_arbitrated', true);
            })
            ->with([
                'member:user_id,username,phone',
                'merchant.user:user_id,username,phone',
                'proofs',
                'chats.user:user_id,username'
            ])
            ->firstOrFail();

        return response()->json([
            'code' => 0,
            'data' => $order,
        ]);
    }

    /**
     * 执行仲裁裁决
     * POST /api/admin/arbitration/{id}/execute
     */
    public function execute(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'release_to_merchant' => 'required|boolean',
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->orderService->executeArbitration($id, $request->release_to_merchant);

            // 记录仲裁结果
            $order = EscrowOrder::find($id);
            $order->arbitration_reason = $request->reason;
            $order->arbitration_admin_id = auth()->id();
            $order->save();

            return response()->json([
                'code' => 0,
                'message' => '仲裁执行成功',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 待仲裁订单统计
     * GET /api/admin/arbitration/stats
     */
    public function stats(): JsonResponse
    {
        $stats = [
            'pending_count' => EscrowOrder::where('status', EscrowOrder::STATUS_ARBITRATING)->count(),
            'completed_count' => EscrowOrder::where('is_arbitrated', true)
                ->where('status', EscrowOrder::STATUS_COMPLETED)->count(),
            'cancelled_count' => EscrowOrder::where('is_arbitrated', true)
                ->where('status', EscrowOrder::STATUS_CANCELLED)->count(),
            'total_count' => EscrowOrder::where(function ($q) {
                $q->where('status', EscrowOrder::STATUS_ARBITRATING)
                  ->orWhere('is_arbitrated', true);
            })->count(),
        ];

        return response()->json([
            'code' => 0,
            'data' => $stats,
        ]);
    }
}
