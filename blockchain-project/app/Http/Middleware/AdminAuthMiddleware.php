<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;

class AdminAuthMiddleware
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
        try {
            // 使用admin guard验证JWT token
            JWTAuth::setRequest($request);
            $admin = JWTAuth::parseToken()->authenticate();
            
            if (!$admin) {
                return response()->json([
                    'code' => 401,
                    'message' => '未登录或token无效',
                ], 401);
            }

            // 将admin设置到auth中
            auth()->setUser($admin);

        } catch (\Tymon\JWTAuth\Exceptions\TokenExpiredException $e) {
            return response()->json([
                'code' => 401,
                'message' => 'Token已过期，请重新登录',
            ], 401);
        } catch (\Tymon\JWTAuth\Exceptions\TokenInvalidException $e) {
            return response()->json([
                'code' => 401,
                'message' => 'Token无效',
            ], 401);
        } catch (\Tymon\JWTAuth\Exceptions\JWTException $e) {
            return response()->json([
                'code' => 401,
                'message' => '未提供Token',
            ], 401);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 401,
                'message' => '认证失败: ' . $e->getMessage(),
            ], 401);
        }

        return $next($request);
    }
}
