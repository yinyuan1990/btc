<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\PlatformPaymentAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 运营后台 - 平台收款账户管理
 */
class PaymentAccountController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    /**
     * 收款账户列表
     * GET /api/admin/payment-account/list
     */
    public function list(Request $request): JsonResponse
    {
        $query = PlatformPaymentAccount::orderBy('sort_order');

        if ($request->has('account_type')) {
            $query->where('account_type', $request->account_type);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $accounts = $query->get();

        return response()->json([
            'code' => 0,
            'data' => $accounts,
        ]);
    }

    /**
     * 创建收款账户
     * POST /api/admin/payment-account/create
     */
    public function create(Request $request): JsonResponse
    {
        $request->validate([
            'account_type' => 'required|in:1,2,3',
            'bank_name' => 'required_if:account_type,1|string|max:50',
            'account_number' => 'required|string|max:100',
            'account_name' => 'required|string|max:50',
            'qr_code_url' => 'nullable|string',
            'daily_limit' => 'required|numeric|min:0',
            'sort_order' => 'nullable|integer',
            'remark' => 'nullable|string|max:500',
        ]);

        $account = PlatformPaymentAccount::create([
            'account_type' => $request->account_type,
            'bank_name' => $request->bank_name,
            'account_number' => $request->account_number,
            'account_name' => $request->account_name,
            'qr_code_url' => $request->qr_code_url,
            'daily_limit' => $request->daily_limit,
            'status' => PlatformPaymentAccount::STATUS_ACTIVE,
            'sort_order' => $request->sort_order ?? 0,
            'remark' => $request->remark,
        ]);

        return response()->json([
            'code' => 0,
            'message' => '创建成功',
            'data' => $account,
        ]);
    }

    /**
     * 更新收款账户
     * PUT /api/admin/payment-account/{id}
     */
    public function update(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'bank_name' => 'nullable|string|max:50',
            'account_number' => 'nullable|string|max:100',
            'account_name' => 'nullable|string|max:50',
            'qr_code_url' => 'nullable|string',
            'daily_limit' => 'nullable|numeric|min:0',
            'sort_order' => 'nullable|integer',
            'remark' => 'nullable|string|max:500',
        ]);

        $account = PlatformPaymentAccount::findOrFail($id);
        $account->update($request->only([
            'bank_name', 'account_number', 'account_name', 'qr_code_url',
            'daily_limit', 'sort_order', 'remark'
        ]));

        return response()->json([
            'code' => 0,
            'message' => '更新成功',
            'data' => $account,
        ]);
    }

    /**
     * 启用/停用收款账户
     * POST /api/admin/payment-account/{id}/toggle-status
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $account = PlatformPaymentAccount::findOrFail($id);

        $account->status = $account->status === PlatformPaymentAccount::STATUS_ACTIVE
            ? PlatformPaymentAccount::STATUS_INACTIVE
            : PlatformPaymentAccount::STATUS_ACTIVE;

        $account->save();

        return response()->json([
            'code' => 0,
            'message' => $account->status === PlatformPaymentAccount::STATUS_ACTIVE ? '已启用' : '已停用',
            'data' => $account,
        ]);
    }

    /**
     * 删除收款账户
     * DELETE /api/admin/payment-account/{id}
     */
    public function delete(int $id): JsonResponse
    {
        $account = PlatformPaymentAccount::findOrFail($id);
        $account->delete();

        return response()->json([
            'code' => 0,
            'message' => '删除成功',
        ]);
    }
}
