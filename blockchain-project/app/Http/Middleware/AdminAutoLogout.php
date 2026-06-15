<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AdminAutoLogout
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = auth('admin')->user();
        
        if ($user) {
            $cacheKey = 'admin_last_activity_' . $user->id;
            $lastActivity = Cache::get($cacheKey);
            $timeout = config('admin.auto_logout_timeout', 1800); // 默认30分钟
            
            // 检查是否超时
            if ($lastActivity && (time() - $lastActivity) > $timeout) {
                // 超时，清除认证
                auth('admin')->logout();
                
                return response()->json([
                    'code' => 401,
                    'message' => '登录已超时，请重新登录',
                    'data' => null
                ], 401);
            }
            
            // 更新最后活动时间
            Cache::put($cacheKey, time(), $timeout);
        }
        
        return $next($request);
    }
}
