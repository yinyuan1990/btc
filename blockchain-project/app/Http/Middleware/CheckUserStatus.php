<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\Escrow\OtcMerchant;
use Carbon\Carbon;
use Closure;

class CheckUserStatus
{
    protected $readOnlyPrefixes = [
        'GET',
    ];

    protected $alwaysAllowed = [
        'escrow/heartbeat',
    ];

    public function handle($request, Closure $next)
    {
        $user = auth('api')->user();
        if (!$user) {
            return $next($request);
        }

        // 封禁用户：直接拒绝（理论上不会到这里，因为登录已拦截）
        if ($user->status == User::user_status_banned) {
            return response()->json([
                'code' => 1006,
                'result_code' => 'FAIL',
                'message' => '您的账号已被封禁，无法操作',
            ]);
        }

        // 冻结用户
        if ($user->status == User::user_status_freeze) {
            // 检查是否到期 → 自动解冻
            if ($user->freeze_until && Carbon::parse($user->freeze_until)->isPast()) {
                $user->status = User::user_status_normal;
                $user->freeze_until = null;
                $user->freeze_reason = null;
                $user->save();

                // 同步解冻承兑商
                OtcMerchant::where('user_id', $user->user_id)
                    ->where('status', OtcMerchant::STATUS_FROZEN)
                    ->whereNotNull('freeze_until')
                    ->where('freeze_until', '<=', Carbon::now())
                    ->update([
                        'status' => OtcMerchant::STATUS_ACTIVE,
                        'freeze_until' => null,
                        'global_switch_status' => 0,
                    ]);

                return $next($request);
            }

            // 检查是否是心跳等始终放行的路由
            $path = $request->path();
            foreach ($this->alwaysAllowed as $allowed) {
                if (strpos($path, $allowed) !== false) {
                    return $next($request);
                }
            }

            // 冻结中：只允许 GET 请求（只读查看）
            if ($request->method() !== 'GET') {
                $msg = '您的账号已被冻结，暂时无法操作';
                if ($user->freeze_until) {
                    $until = Carbon::parse($user->freeze_until)->format('Y-m-d H:i');
                    $msg = "您的账号已被冻结，解冻时间：{$until}";
                }
                return response()->json([
                    'code' => 1007,
                    'result_code' => 'FAIL',
                    'message' => $msg,
                ]);
            }
        }

        return $next($request);
    }
}
