<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tymon\JWTAuth\Facades\JWTAuth;
use PragmaRX\Google2FA\Google2FA;

class AuthController extends Controller
{
    /**
     * 管理员注册
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string|min:4|max:20|unique:admins,username',
            'password' => 'required|string|min:8|max:16',
            'password_confirmation' => 'required|string|same:password',
        ], [
            'username.required' => '请输入用户名',
            'username.min' => '用户名至少4位',
            'username.max' => '用户名最多20位',
            'username.unique' => '用户名已被使用',
            'password.required' => '请输入密码',
            'password.min' => '密码至少8位',
            'password.max' => '密码最多16位',
            'password_confirmation.required' => '请再次输入密码',
            'password_confirmation.same' => '两次密码输入不一致',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => $validator->errors()->first(),
                'data' => $validator->errors()
            ], 400);
        }

        try {
            // 创建管理员账号（直接激活）
            $admin = Admin::create([
                'username' => $request->username,
                'password' => bcrypt($request->password),
                'phone' => null,
                'email' => null,
                'role' => 'admin', // 默认普通管理员
                'permissions' => [],
                'status' => 1, // 直接激活
                'two_factor_enabled' => false,
            ]);

            // 记录注册日志
            $this->logAdminAction($admin->id, 'register', '注册成功', $request);

            return response()->json([
                'code' => 0,
                'message' => '注册成功，请登录',
                'data' => [
                    'id' => $admin->id,
                    'username' => $admin->username,
                    'status' => $admin->status,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '注册失败：' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 管理员登录
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'username' => 'required|string',
            'password' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        // 查找管理员
        $admin = Admin::where('username', $request->username)->first();

        if (!$admin || !Hash::check($request->password, $admin->password)) {
            // 记录登录失败日志
            $this->logAdminAction(null, 'login_failed', '登录失败：用户名或密码错误', $request);
            
            return response()->json([
                'code' => 401,
                'message' => '用户名或密码错误',
                'data' => null
            ], 401);
        }

        // 检查账号状态
        if ($admin->status != 1) {
            return response()->json([
                'code' => 403,
                'message' => '账号已被禁用',
                'data' => null
            ], 403);
        }

        // 检查是否需要二次验证
        if ($admin->two_factor_enabled) {
            // 生成临时token
            $tempToken = JWTAuth::fromUser($admin);
            
            return response()->json([
                'code' => 1021,
                'message' => '需要二次验证',
                'data' => [
                    'temp_token' => $tempToken,
                    'two_factor_type' => $admin->two_factor_type, // sms or google
                    'phone' => $admin->phone ? substr($admin->phone, 0, 3) . '****' . substr($admin->phone, -4) : null,
                ]
            ]);
        }

        // 生成token
        $token = auth('admin')->login($admin);

        // 更新登录信息
        $admin->update([
            'last_login_ip' => $request->ip(),
            'last_login_time' => now(),
        ]);

        // 记录登录成功日志
        $this->logAdminAction($admin->id, 'login', '登录成功', $request);

        // 超级管理员拥有所有权限
        $permissions = $admin->role === 'super_admin' ? ['*'] : ($admin->permissions ?? []);

        return response()->json([
            'code' => 0,
            'message' => '登录成功',
            'data' => [
                'token' => $token,
                'admin' => [
                    'id' => $admin->id,
                    'username' => $admin->username,
                    'role' => $admin->role,
                    'permissions' => $permissions,
                ]
            ]
        ]);
    }

    /**
     * 二次验证
     */
    public function verify2FA(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'temp_token' => 'required|string',
            'code' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        try {
            // 验证临时token
            $admin = JWTAuth::setToken($request->temp_token)->authenticate();
            
            if (!$admin) {
                return response()->json([
                    'code' => 401,
                    'message' => '无效的临时token',
                    'data' => null
                ], 401);
            }

            $verified = false;

            // 验证二次验证码
            if ($admin->two_factor_type === 'google') {
                // 谷歌验证器
                $google2fa = new Google2FA();
                $verified = $google2fa->verifyKey($admin->two_factor_secret, $request->code);
            } elseif ($admin->two_factor_type === 'sms') {
                // 短信验证码（需要实现短信发送逻辑）
                $verified = $this->verifySmsCode($admin->phone, $request->code);
            }

            if (!$verified) {
                return response()->json([
                    'code' => 401,
                    'message' => '验证码错误',
                    'data' => null
                ], 401);
            }

            // 生成正式token
            $token = JWTAuth::fromUser($admin);

            // 更新登录信息
            $admin->update([
                'last_login_ip' => $request->ip(),
                'last_login_time' => now(),
            ]);

            // 记录登录成功日志
            $this->logAdminAction($admin->id, 'login', '登录成功（二次验证）', $request);

            return response()->json([
                'code' => 0,
                'message' => '验证成功',
                'data' => [
                    'token' => $token,
                    'admin' => [
                        'id' => $admin->id,
                        'username' => $admin->username,
                        'role' => $admin->role,
                        'permissions' => $admin->permissions ?? [],
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '验证失败：' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 退出登录
     */
    public function logout(Request $request)
    {
        try {
            $admin = auth('admin')->user();
            
            if ($admin) {
                // 记录登出日志
                $this->logAdminAction($admin->id, 'logout', '退出登录', $request);
            }

            JWTAuth::invalidate(JWTAuth::getToken());

            return response()->json([
                'code' => 0,
                'message' => '退出成功',
                'data' => null
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '退出失败',
                'data' => null
            ], 500);
        }
    }

    /**
     * 检查IP白名单
     */
    public function checkIP(Request $request)
    {
        $whitelist = config('admin.ip_whitelist', []);
        $clientIP = $request->ip();
        
        $allowed = empty($whitelist) || in_array($clientIP, $whitelist);

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'allowed' => $allowed,
                'ip' => $clientIP,
            ]
        ]);
    }

    /**
     * 记录管理员操作日志
     */
    private function logAdminAction($adminId, $type, $content, $request)
    {
        try {
            $admin = $adminId ? Admin::find($adminId) : null;
            
            AdminLog::create([
                'admin_id' => $adminId,
                'admin_name' => $admin ? $admin->username : null,
                'type' => $type,
                'content' => $content,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'result' => 'success',
                'created_at' => now(),
            ]);
        } catch (\Exception $e) {
            // 日志记录失败不影响主流程
            \Log::error('AdminLog failed: ' . $e->getMessage());
        }
    }

    /**
     * 验证短信验证码（需要实现）
     */
    private function verifySmsCode($phone, $code)
    {
        // TODO: 实现短信验证码验证逻辑
        // 这里需要对接短信服务商的API
        return true; // 临时返回true
    }
}
