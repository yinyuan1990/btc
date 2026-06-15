<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AdminIPWhitelist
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
        // 获取IP白名单配置
        $whitelist = config('admin.ip_whitelist', []);
        
        // 如果白名单为空，则不限制
        if (empty($whitelist)) {
            return $next($request);
        }
        
        // 获取客户端IP
        $clientIP = $request->ip();
        
        // 检查IP是否在白名单中
        if (!in_array($clientIP, $whitelist)) {
            return response()->json([
                'code' => 403,
                'message' => 'IP地址不在白名单中，禁止访问',
                'data' => [
                    'ip' => $clientIP
                ]
            ], 403);
        }
        
        return $next($request);
    }
}
