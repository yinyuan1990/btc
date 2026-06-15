<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    public function setup(Request $request): JsonResponse
    {
        $admin = auth('admin')->user();
        $google2fa = new Google2FA();

        if ($admin->two_factor_enabled) {
            return response()->json(['code' => 1, 'message' => 'Google验证已启用，请先关闭后再重新设置']);
        }

        $secret = $google2fa->generateSecretKey();

        $admin->two_factor_secret = $secret;
        $admin->two_factor_type = 'google';
        $admin->save();

        $qrUrl = $google2fa->getQRCodeUrl(
            config('app.name', 'OTC'),
            $admin->username,
            $secret
        );

        return response()->json([
            'code' => 0,
            'data' => [
                'secret' => $secret,
                'qr_url' => $qrUrl,
            ],
        ]);
    }

    public function enable(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string|size:6']);

        $admin = auth('admin')->user();
        if (!$admin->two_factor_secret) {
            return response()->json(['code' => 1, 'message' => '请先获取密钥']);
        }

        $google2fa = new Google2FA();
        $valid = $google2fa->verifyKey($admin->two_factor_secret, $request->code);

        if (!$valid) {
            return response()->json(['code' => 1, 'message' => 'Google验证码错误']);
        }

        $admin->two_factor_enabled = true;
        $admin->save();

        return response()->json(['code' => 0, 'message' => 'Google验证已启用']);
    }

    public function disable(Request $request): JsonResponse
    {
        $request->validate(['code' => 'required|string|size:6']);

        $admin = auth('admin')->user();
        if (!$admin->two_factor_enabled) {
            return response()->json(['code' => 1, 'message' => 'Google验证未启用']);
        }

        $google2fa = new Google2FA();
        if (!$google2fa->verifyKey($admin->two_factor_secret, $request->code)) {
            return response()->json(['code' => 1, 'message' => 'Google验证码错误']);
        }

        $admin->two_factor_enabled = false;
        $admin->two_factor_secret = null;
        $admin->save();

        return response()->json(['code' => 0, 'message' => 'Google验证已关闭']);
    }

    public function status(): JsonResponse
    {
        $admin = auth('admin')->user();
        return response()->json([
            'code' => 0,
            'data' => [
                'enabled' => (bool) $admin->two_factor_enabled,
            ],
        ]);
    }

    public static function verify(Request $request): bool
    {
        $admin = auth('admin')->user();
        if (!$admin->two_factor_enabled) return true;

        $code = $request->input('google_code');
        if (!$code) return false;

        $google2fa = new Google2FA();
        return $google2fa->verifyKey($admin->two_factor_secret, $code);
    }
}
