<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\PlatformPaymentAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 收款账户查询（用户端）
 */
class PaymentAccountController extends Controller
{
    /**
     * 获取可用的收款账户列表
     * GET /api/escrow/payment-account/list
     * 
     * 用于：
     * 1. 会员买U时，查看承兑商的收款账户
     * 2. 承兑商卖U时，查看平台的收款账户
     */
    public function list(Request $request): JsonResponse
    {
        $accountType = $request->input('account_type'); // 1=银行卡 2=支付宝 3=微信

        $accounts = PlatformPaymentAccount::getAvailableAccounts($accountType);

        // 隐藏敏感信息（仅显示部分账号）
        $accounts = $accounts->map(function ($account) {
            return [
                'id' => $account->id,
                'account_type' => $account->account_type,
                'account_type_text' => $account->account_type_text,
                'bank_name' => $account->bank_name,
                'account_number' => $this->maskAccountNumber($account->account_number),
                'account_name' => $account->account_name,
                'qr_code_url' => $account->qr_code_url,
                'daily_limit' => $account->daily_limit,
            ];
        });

        return response()->json([
            'code' => 0,
            'data' => $accounts,
        ]);
    }

    /**
     * 获取指定收款账户详情（用于支付）
     * GET /api/escrow/payment-account/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $account = PlatformPaymentAccount::where('id', $id)
            ->where('status', PlatformPaymentAccount::STATUS_ACTIVE)
            ->firstOrFail();

        return response()->json([
            'code' => 0,
            'data' => [
                'id' => $account->id,
                'account_type' => $account->account_type,
                'account_type_text' => $account->account_type_text,
                'bank_name' => $account->bank_name,
                'account_number' => $account->account_number, // 完整账号
                'account_name' => $account->account_name,
                'qr_code_url' => $account->qr_code_url,
                'remark' => $account->remark,
            ],
        ]);
    }

    /**
     * 隐藏账号中间部分
     */
    protected function maskAccountNumber(string $accountNumber): string
    {
        $length = strlen($accountNumber);

        if ($length <= 8) {
            return substr($accountNumber, 0, 4) . '****';
        }

        return substr($accountNumber, 0, 4) . '****' . substr($accountNumber, -4);
    }
}
