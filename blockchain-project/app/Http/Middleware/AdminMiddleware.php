<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AdminMiddleware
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
        $user = auth()->user();

        if (!$user) {
            return response()->json([
                'code' => 401,
                'message' => '未登录',
            ], 401);
        }

        // 检查是否是管理员（根据实际业务逻辑调整）
        // 可以检查 is_admin 字段或者角色表
        if (!$this->isAdmin($user)) {
            return response()->json([
                'code' => 403,
                'message' => '无权限访问',
            ], 403);
        }

        return $next($request);
    }

    /**
     * 判断是否是管理员
     */
    protected function isAdmin($user): bool
    {
        // 方式1：检查字段
        if (isset($user->is_admin) && $user->is_admin) {
            return true;
        }

        // 方式2：检查特定用户ID（超级管理员）
        $adminIds = config('escrow.admin_user_ids', [1]);
        if (in_array($user->user_id, $adminIds)) {
            return true;
        }

        // 方式3：检查角色（如果有角色系统）
        // if ($user->hasRole('admin')) {
        //     return true;
        // }

        return false;
    }
}
