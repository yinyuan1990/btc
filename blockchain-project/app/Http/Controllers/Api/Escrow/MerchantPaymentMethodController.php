<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantPaymentMethodController extends ApiController
{
    /**
     * 获取承兑商收款方式列表（脱敏）
     * 直接读 user_payments 表，承兑商和会员共用同一套收款方式管理
     */
    public function getMerchantPaymentMethods($merchantId)
    {
        $merchant = DB::table('otc_merchants')->where('id', $merchantId)->first();
        if (!$merchant) {
            return $this->successWithData([]);
        }

        $allMethods = DB::table('user_payments')
            ->where('user_id', $merchant->user_id)
            ->where('status', 1)
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();

        // Per pay_type: return only the default one (or the first if none marked default)
        $methods = $allMethods->groupBy('pay_type')->map(function ($group) {
            return $group->first();
        })->values()->map(function ($m) {
            $type = $m->pay_type === 'bank_card' ? 'bank' : $m->pay_type;
            $maskedNumber = $this->maskAccountNumber($m->card_no, $type);

            return [
                'id' => $m->id,
                'type' => $type,
                'accountName' => $m->real_name ?? '',
                'accountNumber' => $m->card_no ?? '',
                'maskedAccountNumber' => $maskedNumber,
                'bankName' => $m->bank_name ?? '',
                'bankBranch' => $m->open_bank ?? '',
                'qrCodeUrl' => $m->code_img ? (str_starts_with($m->code_img, 'http') ? $m->code_img : config('app.url') . '/' . ltrim($m->code_img, '/')) : '',
            ];
        });

        return $this->successWithData($methods->values()->all());
    }

    /**
     * 添加收款方式（承兑商）
     */
    public function addPaymentMethod(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'type' => 'required|in:bank,alipay,wechat',
            'account_name' => 'nullable|string|max:100',
            'account_number' => 'required|string|max:100',
            'bank_name' => 'required_if:type,bank|string|max:100',
        ])) return $vr;

        $user = auth('api')->user();

        $merchant = DB::table('otc_merchants')->where('user_id', $user->user_id)->first();
        if (!$merchant) {
            return $this->error(1001, '您不是承兑商');
        }

        $kycName = $merchant->real_name;
        if (!$kycName) {
            $auth = DB::table('user_auth')->where('user_id', $user->user_id)->where('status', 2)->first();
            $kycName = $auth ? $auth->real_name : null;
        }
        if (!$kycName) {
            return $this->error(1001, '请先完成实名认证');
        }

        $accountName = $request->account_name;
        if ($accountName && $accountName !== $kycName) {
            return $this->error(1002, '收款人姓名必须与实名认证姓名（' . $kycName . '）一致');
        }
        $accountName = $kycName;

        $methodId = DB::table('merchant_payment_methods')->insertGetId([
            'merchant_id' => $merchant->id,
            'type' => $request->type,
            'account_name' => $accountName,
            'account_number' => $request->account_number,
            'bank_name' => $request->bank_name ?? null,
            'bank_branch' => $request->bank_branch ?? null,
            'qr_code_url' => $request->qr_code_url ?? null,
            'is_enabled' => 1,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->successWithData(['id' => $methodId], '添加成功');
    }

    /**
     * 更新收款方式
     */
    public function updatePaymentMethod(Request $request, $id)
    {
        $user = auth('api')->user();
        $merchant = DB::table('otc_merchants')->where('user_id', $user->user_id)->first();

        if (!$merchant) {
            return $this->error('您不是承兑商');
        }

        $method = DB::table('merchant_payment_methods')
            ->where('id', $id)
            ->where('merchant_id', $merchant->id)
            ->first();

        if (!$method) {
            return $this->error('收款方式不存在');
        }

        $updateData = [];

        if ($request->filled('account_name')) {
            $kycName = $merchant->real_name;
            if (!$kycName) {
                $auth = DB::table('user_auth')->where('user_id', $user->user_id)->where('status', 2)->first();
                $kycName = $auth ? $auth->real_name : null;
            }
            if ($kycName && $request->account_name !== $kycName) {
                return $this->error(1002, '收款人姓名必须与实名认证姓名一致');
            }
            $updateData['account_name'] = $request->account_name;
        }

        if ($request->filled('account_number')) {
            $updateData['account_number'] = $request->account_number;
        }

        if ($request->filled('bank_name')) {
            $updateData['bank_name'] = $request->bank_name;
        }

        if ($request->filled('bank_branch')) {
            $updateData['bank_branch'] = $request->bank_branch;
        }

        if ($request->filled('qr_code_url')) {
            $updateData['qr_code_url'] = $request->qr_code_url;
        }

        if ($request->filled('is_enabled')) {
            $updateData['is_enabled'] = $request->is_enabled;
        }

        $updateData['updated_at'] = now();

        DB::table('merchant_payment_methods')
            ->where('id', $id)
            ->update($updateData);

        return $this->success('更新成功');
    }

    /**
     * 删除收款方式
     */
    public function deletePaymentMethod($id)
    {
        $user = auth('api')->user();
        $merchant = DB::table('otc_merchants')->where('user_id', $user->user_id)->first();

        if (!$merchant) {
            return $this->error(1001, '您不是承兑商');
        }

        $deleted = DB::table('merchant_payment_methods')
            ->where('id', $id)
            ->where('merchant_id', $merchant->id)
            ->delete();

        if (!$deleted) {
            return $this->error(1002, '收款方式不存在');
        }

        return $this->success('删除成功');
    }

    /**
     * 获取我的收款方式列表（承兑商）
     */
    public function getMyPaymentMethods()
    {
        $user = auth('api')->user();
        $merchant = DB::table('otc_merchants')->where('user_id', $user->user_id)->first();

        if (!$merchant) {
            return $this->error('您不是承兑商');
        }

        $methods = DB::table('merchant_payment_methods')
            ->where('merchant_id', $merchant->id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function ($method) {
                return [
                    'id' => $method->id,
                    'type' => $method->type,
                    'accountName' => $method->account_name,
                    'accountNumber' => $method->account_number,
                    'bankName' => $method->bank_name,
                    'bankBranch' => $method->bank_branch,
                    'qrCodeUrl' => $method->qr_code_url,
                    'isEnabled' => $method->is_enabled,
                    'sortOrder' => $method->sort_order,
                    'createdAt' => $method->created_at,
                ];
            });

        return $this->successWithData($methods->values()->all());
    }

    /**
     * 账号脱敏处理
     */
    private function maskAccountNumber($number, $type)
    {
        if (!$number) {
            return '';
        }

        switch ($type) {
            case 'bank':
                // 银行卡：只显示后4位，如 **** **** **** 1234
                $length = strlen($number);
                if ($length <= 4) {
                    return $number;
                }
                return str_repeat('*', $length - 4) . substr($number, -4);

            case 'alipay':
                // 支付宝：如果是手机号，显示前3后4；如果是邮箱，显示前3和@后的域名
                if (strpos($number, '@') !== false) {
                    list($local, $domain) = explode('@', $number);
                    return substr($local, 0, 3) . '***@' . $domain;
                } else {
                    // 手机号
                    $length = strlen($number);
                    if ($length <= 7) {
                        return $number;
                    }
                    return substr($number, 0, 3) . '****' . substr($number, -4);
                }

            case 'wechat':
                // 微信：显示前3后2
                $length = strlen($number);
                if ($length <= 5) {
                    return $number;
                }
                return substr($number, 0, 3) . str_repeat('*', $length - 5) . substr($number, -2);

            default:
                return $number;
        }
    }
}
