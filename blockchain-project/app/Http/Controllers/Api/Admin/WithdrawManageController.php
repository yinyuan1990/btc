<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\WithdrawOrder;
use App\Services\Escrow\WithdrawService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 运营后台 - 提现管理控制器
 */
class WithdrawManageController extends Controller
{
    protected WithdrawService $withdrawService;

    public function __construct(WithdrawService $withdrawService)
    {
        $this->middleware('auth:admin');
        $this->withdrawService = $withdrawService;
    }

    /**
     * 提现订单列表
     * GET /api/admin/withdraw/list
     */
    public function list(Request $request): JsonResponse
    {
        $query = WithdrawOrder::with('merchant.user:user_id,username,phone')
            ->orderByDesc('created_at');

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        if ($request->has('merchant_id')) {
            $query->where('merchant_id', $request->merchant_id);
        }

        $withdraws = $query->paginate(20);

        return response()->json([
            'code' => 0,
            'data' => $withdraws,
        ]);
    }

    /**
     * 提现订单详情
     * GET /api/admin/withdraw/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $withdraw = WithdrawOrder::with('merchant.user:user_id,username,phone')
            ->findOrFail($id);

        return response()->json([
            'code' => 0,
            'data' => $withdraw,
        ]);
    }

    /**
     * 审核提现订单
     * POST /api/admin/withdraw/{id}/review
     */
    public function review(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'approved' => 'required|boolean',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $this->withdrawService->reviewWithdraw(
                $id,
                $request->approved,
                $request->reason ?? ''
            );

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
     * 提现统计
     * GET /api/admin/withdraw/stats
     */
    public function stats(Request $request): JsonResponse
    {
        $dateRange = $request->input('date_range', 'today');

        $query = WithdrawOrder::query();

        switch ($dateRange) {
            case 'today':
                $query->whereDate('created_at', today());
                break;
            case 'week':
                $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                break;
            case 'month':
                $query->whereMonth('created_at', now()->month);
                break;
        }

        $stats = [
            'pending_count' => (clone $query)->where('status', WithdrawOrder::STATUS_PENDING)->count(),
            'pending_amount' => (clone $query)->where('status', WithdrawOrder::STATUS_PENDING)->sum('amount'),
            'completed_count' => (clone $query)->where('status', WithdrawOrder::STATUS_COMPLETED)->count(),
            'completed_amount' => (clone $query)->where('status', WithdrawOrder::STATUS_COMPLETED)->sum('amount'),
            'rejected_count' => (clone $query)->where('status', WithdrawOrder::STATUS_REJECTED)->count(),
        ];

        return response()->json([
            'code' => 0,
            'data' => $stats,
        ]);
    }
}
