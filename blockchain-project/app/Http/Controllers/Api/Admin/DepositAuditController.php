<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DepositRecord;
use App\Models\WithdrawalRecord;
use App\Services\Escrow\MerchantDepositAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepositAuditController extends Controller
{
    protected $auditService;

    public function __construct(MerchantDepositAuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    /**
     * 充值记录列表
     */
    public function depositList(Request $request): JsonResponse
    {
        $perPage = (int)$request->get('page_size', 20);
        $query = DepositRecord::orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        $data = $query->paginate($perPage);
        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $data->items(),
                'total' => $data->total(),
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'last_page' => $data->lastPage(),
            ],
        ]);
    }

    /**
     * 提现记录列表
     */
    public function withdrawList(Request $request): JsonResponse
    {
        $perPage = (int)$request->get('page_size', 20);
        $query = WithdrawalRecord::orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        $data = $query->paginate($perPage);
        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $data->items(),
                'total' => $data->total(),
                'current_page' => $data->currentPage(),
                'per_page' => $data->perPage(),
                'last_page' => $data->lastPage(),
            ],
        ]);
    }

    /**
     * 链上验证充值交易（不审核，仅验证）
     */
    public function verifyDeposit(int $id): JsonResponse
    {
        $result = $this->auditService->verifyDepositOnChain($id);
        return response()->json([
            'code' => 0,
            'message' => $result['verified'] ? '链上验证通过' : '链上验证未通过',
            'data' => $result,
        ]);
    }

    /**
     * 审核充值（自动链上验证）
     */
    public function reviewDeposit(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'approve' => 'required|boolean',
        ]);

        $record = $this->auditService->reviewDeposit(
            $id,
            $request->boolean('approve')
        );

        return response()->json([
            'code' => 0,
            'message' => '审核完成',
            'data' => $record,
        ]);
    }

    /**
     * 审核提现
     */
    public function reviewWithdraw(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'approve' => 'required|boolean',
            'reject_reason' => 'nullable|string|max:255',
        ]);

        $record = $this->auditService->reviewWithdrawal(
            $id,
            $request->boolean('approve'),
            $request->reject_reason
        );

        return response()->json([
            'code' => 0,
            'message' => '审核完成',
            'data' => $record,
        ]);
    }

    /**
     * 重试提现链上转账（针对 approved/processing 且无 tx_hash 的记录）
     */
    public function retryWithdrawTransfer(int $id): JsonResponse
    {
        $record = $this->auditService->retryWithdrawalTransfer($id);

        return response()->json([
            'code' => 0,
            'message' => $record->status === 'completed' ? '转账成功' : '转账仍在处理中',
            'data' => $record,
        ]);
    }
}

