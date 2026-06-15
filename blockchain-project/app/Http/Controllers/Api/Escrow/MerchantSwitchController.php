<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MerchantSwitchController extends ApiController
{
    /**
     * 获取承兑商全局开关状态
     */
    public function getStatus()
    {
        $user = auth('api')->user();
        $merchant = OtcMerchant::where('user_id', $user->user_id)->first();
        if (!$merchant) {
            return $this->error('您不是承兑商');
        }

        return $this->successWithData([
            'status' => (int)($merchant->global_switch_status ?? 1),
        ]);
    }

    /**
     * 切换承兑商全局开关（同步启停所有挂单，并记录日志）
     */
    public function toggle(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'status' => 'required|in:0,1',
        ])) return $vr;

        $user = auth('api')->user();
        $merchant = OtcMerchant::where('user_id', $user->user_id)->first();
        if (!$merchant) {
            return $this->error('您不是承兑商');
        }

        $targetStatus = (int)$request->status;

        return DB::transaction(function () use ($merchant, $targetStatus, $request) {
            // 更新商户开关
            $merchant = OtcMerchant::lockForUpdate()->findOrFail($merchant->id);
            $merchant->global_switch_status = $targetStatus;
            $merchant->save();

            $affected = 0;
            if ($targetStatus === 0) {
                // 关闭：停用所有挂单 + 立即清除在线状态
                $affected = MerchantListing::where('merchant_id', $merchant->id)
                    ->where('status', MerchantListing::STATUS_ACTIVE)
                    ->update(['status' => MerchantListing::STATUS_INACTIVE]);
                Cache::forget('user-is-online-' . $merchant->user_id);
            } else {
                // 开启：立刻写入在线状态（不用等下一次心跳）
                Cache::put('user-is-online-' . $merchant->user_id, true, now()->addSeconds(15));
            }

            // 记录日志
            DB::table('merchant_order_switch_logs')->insert([
                'merchant_id' => $merchant->id,
                'action' => $targetStatus === 1 ? 'enable' : 'disable',
                'affected_orders' => $affected,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string)$request->userAgent(), 0, 255),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $this->successWithData([
                'status' => $targetStatus,
                'affected_orders' => $affected,
            ], '操作成功');
        });
    }
}

