<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Services\Escrow\MerchantDepositAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class DepositController extends Controller
{
    protected $auditService;

    public function __construct(MerchantDepositAuditService $auditService)
    {
        $this->auditService = $auditService;
    }

    /**
     * 提交保证金充值申请
     */
    public function applyDeposit(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.0001',
            'tx_hash' => 'required|string|max:120',
            'from_address' => 'nullable|string|max:120',
            'to_address' => 'required|string|max:120',
            'chain' => 'nullable|string|max:20',
        ], [
            'to_address.required' => '请填写或确认平台收款地址（请从页面复制，勿手输错误地址）',
        ]);

        $platform = (string)config('blockchain.tron.platform_address');
        if ($platform === '') {
            return response()->json([
                'code' => 500,
                'message' => '系统未配置平台收款地址，请联系管理员',
                'data' => null,
            ], 500);
        }

        $to = trim((string)$request->to_address);
        if ($to !== trim($platform)) {
            return response()->json([
                'code' => 400,
                'message' => '收款地址与平台官方地址不一致，请从本页复制的地址转账，勿使用其他渠道地址',
                'data' => null,
            ], 400);
        }

        $userId = auth()->id();
        $record = $this->auditService->applyDeposit($userId, $request->all());

        // 提交后返回平台收款地址，供前端展示
        return response()->json([
            'code' => 0,
            'message' => '提交成功，待审核',
            'data' => $record,
        ]);
    }

    /**
     * 提交保证金提现申请
     */
    public function applyWithdraw(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.0001',
            'to_address' => 'required|string|max:120',
            'chain' => 'nullable|string|max:20',
            'gas_fee' => 'nullable|numeric|min:0',
            'pay_password' => 'required|string',
        ], [
            'pay_password.required' => '请输入支付密码',
        ]);

        $user = auth('api')->user();
        if (!$user->payword || !Hash::check($request->pay_password, $user->payword)) {
            return response()->json([
                'code' => 400,
                'message' => '支付密码错误',
                'data' => null,
            ], 400);
        }

        $userId = $user->user_id ?? $user->id;
        $record = $this->auditService->applyWithdrawal($userId, $request->except('pay_password'));

        return response()->json([
            'code' => 0,
            'message' => '提现申请已提交，待审核',
            'data' => $record,
        ]);
    }

    /**
     * 获取平台收款地址（承兑商转账目标）
     */
    public function getPlatformAddress(): JsonResponse
    {
        return response()->json([
            'code' => 0,
            'data' => [
                'address' => config('blockchain.tron.platform_address'),
                'chain' => 'TRC20',
                'network' => config('app.env') === 'production' ? 'TRON Mainnet' : 'TRON Shasta Testnet',
                'token' => 'USDT',
            ],
        ]);
    }

    /**
     * 我提交的充值记录
     */
    public function myDeposits(Request $request): JsonResponse
    {
        $userId = auth()->id();
        $perPage = (int)$request->get('page_size', 20);
        $data = \App\Models\DepositRecord::where('user_id', $userId)
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'code' => 0,
            'data' => $data,
        ]);
    }

    /**
     * 我提交的提现记录
     */
    public function myWithdrawals(Request $request): JsonResponse
    {
        $userId = auth()->id();
        $perPage = (int)$request->get('page_size', 20);
        $data = \App\Models\WithdrawalRecord::where('user_id', $userId)
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'code' => 0,
            'data' => $data,
        ]);
    }
}

