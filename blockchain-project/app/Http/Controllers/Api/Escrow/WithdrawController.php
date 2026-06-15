<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Services\Escrow\WithdrawService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 提现控制器
 */
class WithdrawController extends Controller
{
    protected WithdrawService $withdrawService;

    public function __construct(WithdrawService $withdrawService)
    {
        $this->middleware('auth:api');
        $this->withdrawService = $withdrawService;
    }

    /**
     * 创建USDT提现
     * POST /api/escrow/withdraw/usdt
     */
    public function createUsdtWithdraw(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.000001',
            'address' => 'required|string|regex:/^0x[a-fA-F0-9]{40}$/',
        ]);

        try {
            $userId = auth()->id();
            $withdraw = $this->withdrawService->createUsdtWithdraw(
                $userId,
                $request->amount,
                $request->address
            );

            return response()->json([
                'code' => 0,
                'message' => '提现申请已提交',
                'data' => [
                    'withdraw_id' => $withdraw->id,
                    'order_no' => $withdraw->order_no,
                    'amount' => $withdraw->amount,
                    'fee' => $withdraw->fee,
                    'actual_amount' => $withdraw->actual_amount,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 创建CNY提现
     * POST /api/escrow/withdraw/cny
     */
    public function createCnyWithdraw(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'bank_name' => 'required|string',
            'bank_account' => 'required|string',
            'account_name' => 'required|string',
        ]);

        try {
            $userId = auth()->id();
            $bankInfo = [
                'bank_name' => $request->bank_name,
                'bank_account' => $request->bank_account,
                'account_name' => $request->account_name,
            ];

            $withdraw = $this->withdrawService->createCnyWithdraw(
                $userId,
                $request->amount,
                $bankInfo
            );

            return response()->json([
                'code' => 0,
                'message' => '提现申请已提交',
                'data' => [
                    'withdraw_id' => $withdraw->id,
                    'order_no' => $withdraw->order_no,
                    'amount' => $withdraw->amount,
                    'fee' => $withdraw->fee,
                    'actual_amount' => $withdraw->actual_amount,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 提现记录列表
     * GET /api/escrow/withdraw/list
     */
    public function list(Request $request): JsonResponse
    {
        $userId = auth()->id();

        $query = \App\Models\Escrow\WithdrawOrder::where('user_id', $userId)
            ->orderByDesc('created_at');

        if ($request->has('asset_type')) {
            $query->where('asset_type', $request->asset_type);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $withdraws = $query->paginate(20);

        return response()->json([
            'code' => 0,
            'data' => $withdraws,
        ]);
    }

    /**
     * 提现详情
     * GET /api/escrow/withdraw/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $userId = auth()->id();

        $withdraw = \App\Models\Escrow\WithdrawOrder::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();

        return response()->json([
            'code' => 0,
            'data' => $withdraw,
        ]);
    }
}
