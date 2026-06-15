<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserWalletAddressController extends ApiController
{
    /**
     * 获取我的默认收U地址（BSC）
     */
    public function getDefault()
    {
        $user = auth('api')->user();

        $address = DB::table('user_wallet_addresses')
            ->where('user_id', $user->user_id)
            ->where('chain', 'BSC')
            ->where('is_default', 1)
            ->first();

        return $this->successWithData([
            'address' => $address ? $address->address : null,
            'remark' => $address ? $address->remark : null,
            'chain' => 'BSC',
        ]);
    }

    /**
     * 设置默认收U地址（BSC，修改需支付密码）
     */
    public function setDefault(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'address' => 'required|string|regex:/^0x[a-fA-F0-9]{40}$/',
            'remark' => 'nullable|string|max:255',
            'payword' => 'required|string',
        ])) return $vr;

        $user = auth('api')->user();

        if (!$user->payword || !Hash::check($request->payword, $user->payword)) {
            return $this->error('交易密码错误');
        }

        DB::beginTransaction();
        try {
            DB::table('user_wallet_addresses')
                ->where('user_id', $user->user_id)
                ->where('chain', 'BSC')
                ->update(['is_default' => 0]);

            $existing = DB::table('user_wallet_addresses')
                ->where('user_id', $user->user_id)
                ->where('chain', 'BSC')
                ->where('address', $request->address)
                ->first();

            if ($existing) {
                DB::table('user_wallet_addresses')
                    ->where('id', $existing->id)
                    ->update([
                        'remark' => $request->remark,
                        'is_default' => 1,
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('user_wallet_addresses')->insert([
                    'user_id' => $user->user_id,
                    'chain' => 'BSC',
                    'address' => $request->address,
                    'remark' => $request->remark,
                    'is_default' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::commit();
            return $this->success('保存成功');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('保存失败：' . $e->getMessage());
        }
    }
}

