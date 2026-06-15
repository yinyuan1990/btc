<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use App\Http\Controllers\Controller;
use Tymon\JWTAuth\Facades\JWTAuth;

class BroadcastingAuthController extends Controller
{
    /**
     * 统一的广播认证端点
     * 支持用户和管理员认证
     */
    public function authenticate(Request $request)
    {
        $channelName = $request->input('channel_name');
        
        // 写入文件日志
        file_put_contents(
            storage_path('logs/broadcast_auth.log'),
            date('Y-m-d H:i:s') . " - Channel: {$channelName}, Token: " . substr($request->bearerToken() ?? 'none', 0, 20) . "\n",
            FILE_APPEND
        );
        
        // 如果是管理员频道，使用admin guard
        if (str_contains($channelName, 'customer-service-admin')) {
            try {
                // 使用admin guard验证JWT token
                $admin = JWTAuth::setToken($request->bearerToken())->authenticate();
                
                if ($admin) {
                    file_put_contents(
                        storage_path('logs/broadcast_auth.log'),
                        date('Y-m-d H:i:s') . " - Admin authenticated: {$admin->id}\n",
                        FILE_APPEND
                    );
                    
                    // 临时设置admin为当前用户，让Broadcast::auth()能够工作
                    auth()->setUser($admin);
                    
                    // 使用Laravel的标准广播认证
                    return Broadcast::auth($request);
                }
            } catch (\Exception $e) {
                file_put_contents(
                    storage_path('logs/broadcast_auth.log'),
                    date('Y-m-d H:i:s') . " - Admin auth error: {$e->getMessage()}\n",
                    FILE_APPEND
                );
                return response()->json(['message' => 'Unauthorized'], 403);
            }
        }
        
        // 否则使用默认的api guard
        try {
            $user = JWTAuth::setToken($request->bearerToken())->authenticate();
            if ($user) {
                auth()->setUser($user);
                return Broadcast::auth($request);
            }
        } catch (\Exception $e) {
            file_put_contents(
                storage_path('logs/broadcast_auth.log'),
                date('Y-m-d H:i:s') . " - User auth error: {$e->getMessage()}\n",
                FILE_APPEND
            );
        }
        
        return response()->json(['message' => 'Unauthorized'], 403);
    }
}
