<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use App\Models\UserAuth;
use App\Models\UserPayment;
use Illuminate\Http\Request;

class UserPaymentController extends ApiController
{
    /**
     * 获取我的收款方式列表
     */
    public function myList()
    {
        $user = auth('api')->user();

        $list = UserPayment::query()
            ->where('user_id', $user->user_id)
            ->orderByDesc('status')
            ->orderByDesc('id')
            ->get()
            ->map(function (UserPayment $p) {
                return [
                    'id' => $p->id,
                    'payType' => $p->pay_type,
                    'payTypeText' => $p->pay_type_text,
                    'bankName' => $p->bank_name,
                    'realName' => $p->real_name,
                    'cardNo' => $p->card_no,
                    'openBank' => $p->open_bank,
                    'codeImg' => $p->code_img ? getFullPath($p->code_img) : null,
                    'status' => (int)$p->status,
                    'isDefault' => (int)$p->is_default,
                    'createdAt' => $p->created_at,
                ];
            });

        return $this->successWithData($list->values()->all());
    }

    /**
     * 添加收款方式（实名自动带入）
     */
    public function add(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'pay_type' => 'required|in:bank_card,alipay,wechat',
            'bank_name' => 'required_if:pay_type,bank_card|string|max:100',
            'card_no' => 'required|string|max:50',
            'open_bank' => 'nullable|string|max:100',
            'code_img' => 'nullable|string|max:1000',
        ])) return $vr;

        $user = auth('api')->user();

        $realName = $this->getUserRealName($user->user_id);
        if (!$realName) {
            return $this->error(1001, '请先完成实名认证');
        }

        $existCount = UserPayment::query()
            ->where('user_id', $user->user_id)
            ->where('pay_type', $request->pay_type)
            ->where('status', 1)
            ->count();

        $id = UserPayment::query()->create([
            'user_id' => $user->user_id,
            'pay_type' => $request->pay_type,
            'bank_name' => $request->bank_name,
            'real_name' => $realName,
            'card_no' => $request->card_no,
            'open_bank' => $request->open_bank,
            'code_img' => $request->code_img,
            'status' => 1,
            'is_default' => $existCount === 0 ? 1 : 0,
        ])->id;

        return $this->successWithData(['id' => $id], '添加成功');
    }

    /**
     * 更新收款方式（实名不可改）
     */
    public function update(Request $request, $id)
    {
        if ($vr = $this->verifyField($request->all(), [
            'bank_name' => 'nullable|string|max:100',
            'card_no' => 'nullable|string|max:50',
            'open_bank' => 'nullable|string|max:100',
            'code_img' => 'nullable|string|max:1000',
            'status' => 'nullable|in:0,1',
        ])) return $vr;

        $user = auth('api')->user();

        $payment = UserPayment::query()
            ->where('id', $id)
            ->where('user_id', $user->user_id)
            ->first();

        if (!$payment) {
            return $this->error(1001, '收款方式不存在');
        }

        // 关闭时校验至少留一种
        if ($request->has('status') && (int)$request->status === 0) {
            $enabledCount = UserPayment::query()
                ->where('user_id', $user->user_id)
                ->where('status', 1)
                ->count();

            if ($enabledCount <= 1 && (int)$payment->status === 1) {
                return $this->error(1002, '至少需要启用一种收款方式');
            }
        }

        $update = [];
        if ($request->filled('bank_name')) $update['bank_name'] = $request->bank_name;
        if ($request->filled('card_no')) $update['card_no'] = $request->card_no;
        if ($request->filled('open_bank')) $update['open_bank'] = $request->open_bank;
        if ($request->filled('code_img')) $update['code_img'] = $request->code_img;
        if ($request->has('status')) $update['status'] = (int)$request->status;

        // 强制同步实名（不可改，但可因KYC更新而变化）
        $realName = $this->getUserRealName($user->user_id);
        if ($realName) $update['real_name'] = $realName;

        $payment->update($update);

        // Disabling a default → pass default to another enabled account of same type
        if ($request->has('status') && (int)$request->status === 0 && (int)$payment->is_default === 1) {
            $payment->update(['is_default' => 0]);
            $next = UserPayment::query()
                ->where('user_id', $user->user_id)
                ->where('pay_type', $payment->pay_type)
                ->where('status', 1)
                ->where('id', '!=', $payment->id)
                ->first();
            if ($next) {
                $next->update(['is_default' => 1]);
            }
        }

        // Enabling an account → auto-set as default if no other of same type is default
        if ($request->has('status') && (int)$request->status === 1) {
            $hasDefault = UserPayment::query()
                ->where('user_id', $user->user_id)
                ->where('pay_type', $payment->pay_type)
                ->where('is_default', 1)
                ->exists();
            if (!$hasDefault) {
                $payment->update(['is_default' => 1]);
            }
        }

        return $this->success('更新成功');
    }

    /**
     * 删除收款方式（校验至少留一种启用）
     */
    public function delete($id)
    {
        $user = auth('api')->user();

        $payment = UserPayment::query()
            ->where('id', $id)
            ->where('user_id', $user->user_id)
            ->first();

        if (!$payment) {
            return $this->error(1001, '收款方式不存在');
        }

        if ((int)$payment->status === 1) {
            $enabledCount = UserPayment::query()
                ->where('user_id', $user->user_id)
                ->where('status', 1)
                ->count();

            if ($enabledCount <= 1) {
                return $this->error(1002, '至少需要启用一种收款方式，无法删除');
            }
        }

        $wasDefault = (int)$payment->is_default === 1;
        $payType = $payment->pay_type;
        $payment->delete();

        if ($wasDefault) {
            $next = UserPayment::query()
                ->where('user_id', $user->user_id)
                ->where('pay_type', $payType)
                ->where('status', 1)
                ->first();
            if ($next) {
                $next->update(['is_default' => 1]);
            }
        }

        return $this->success('删除成功');
    }

    /**
     * 设置某个收款方式为同类型默认
     */
    public function setDefault($id)
    {
        $user = auth('api')->user();

        $payment = UserPayment::query()
            ->where('id', $id)
            ->where('user_id', $user->user_id)
            ->first();

        if (!$payment) {
            return $this->error(1001, '收款方式不存在');
        }

        if ((int)$payment->status !== 1) {
            return $this->error(1002, '请先启用该收款方式');
        }

        // 同类型全部取消默认
        UserPayment::query()
            ->where('user_id', $user->user_id)
            ->where('pay_type', $payment->pay_type)
            ->update(['is_default' => 0]);

        // 当前设为默认
        $payment->update(['is_default' => 1]);

        return $this->success('设置成功');
    }

    private function getUserRealName($userId): ?string
    {
        $auth = UserAuth::query()->where('user_id', $userId)->where('status', 2)->first();
        return $auth ? $auth->real_name : null;
    }
}

