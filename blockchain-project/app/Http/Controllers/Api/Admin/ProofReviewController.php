<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\OrderProof;
use App\Models\Escrow\EscrowOrder;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 运营后台 - 凭证审核控制器
 */
class ProofReviewController extends Controller
{
    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        $this->middleware('auth:admin');
        $this->orderService = $orderService;
    }

    /**
     * 待审核凭证列表
     * GET /api/admin/proof/pending
     */
    public function pending(Request $request): JsonResponse
    {
        $query = OrderProof::where('status', OrderProof::STATUS_PENDING)
            ->with([
                'order.member:user_id,username,phone',
                'order.merchant.user:user_id,username,phone',
                'uploader:user_id,username'
            ])
            ->orderByDesc('created_at');

        $proofs = $query->paginate(20);

        return response()->json([
            'code' => 0,
            'data' => $proofs,
        ]);
    }

    /**
     * 审核凭证
     * POST /api/admin/proof/{id}/review
     */
    public function review(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'approved' => 'required|boolean',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $proof = OrderProof::findOrFail($id);

            if ($proof->status !== OrderProof::STATUS_PENDING) {
                return response()->json([
                    'code' => 1,
                    'message' => '凭证已审核',
                ], 400);
            }

            $proof->status = $request->approved ? OrderProof::STATUS_APPROVED : OrderProof::STATUS_REJECTED;
            $proof->review_reason = $request->reason;
            $proof->reviewed_by = auth()->id();
            $proof->reviewed_at = now();
            $proof->save();

            // 如果审核通过，自动释放订单
            if ($request->approved) {
                $order = $proof->order;
                if ($order && $order->status === EscrowOrder::STATUS_PAID) {
                    $this->orderService->releaseOrder($order->id);
                }
            }

            return response()->json([
                'code' => 0,
                'message' => $request->approved ? '审核通过' : '审核拒绝',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 凭证详情
     * GET /api/admin/proof/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $proof = OrderProof::with([
            'order.member:user_id,username,phone',
            'order.merchant.user:user_id,username,phone',
            'uploader:user_id,username',
            'reviewer:user_id,username'
        ])->findOrFail($id);

        return response()->json([
            'code' => 0,
            'data' => $proof,
        ]);
    }

    /**
     * 凭证统计
     * GET /api/admin/proof/stats
     */
    public function stats(): JsonResponse
    {
        $stats = [
            'pending_count' => OrderProof::where('status', OrderProof::STATUS_PENDING)->count(),
            'approved_count' => OrderProof::where('status', OrderProof::STATUS_APPROVED)
                ->whereDate('reviewed_at', today())
                ->count(),
            'rejected_count' => OrderProof::where('status', OrderProof::STATUS_REJECTED)
                ->whereDate('reviewed_at', today())
                ->count(),
        ];

        return response()->json([
            'code' => 0,
            'data' => $stats,
        ]);
    }
}
