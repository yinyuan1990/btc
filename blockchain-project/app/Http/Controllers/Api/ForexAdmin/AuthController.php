<?php

namespace App\Http\Controllers\Api\ForexAdmin;

use App\Http\Controllers\Controller;
use App\Models\ForexPlatform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    private static function generateToken(int $platformId): string
    {
        $payload = json_encode([
            'sub' => $platformId,
            'type' => 'forex_admin',
            'exp' => time() + 86400 * 7,
        ]);
        $base = rtrim(base64_encode($payload), '=');
        $sig = hash_hmac('sha256', $base, config('app.key'));
        return $base . '.' . $sig;
    }

    public static function parseToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) return null;

        $expectedSig = hash_hmac('sha256', $parts[0], config('app.key'));
        if (!hash_equals($expectedSig, $parts[1])) return null;

        $payload = json_decode(base64_decode($parts[0]), true);
        if (!$payload) return null;
        if (($payload['type'] ?? '') !== 'forex_admin') return null;
        if (($payload['exp'] ?? 0) < time()) return null;

        return $payload;
    }

    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'account' => 'required|string',
            'password' => 'required|string',
        ]);

        $platform = ForexPlatform::where('login_account', $request->account)->first();

        if (!$platform || !Hash::check($request->password, $platform->login_password)) {
            return response()->json(['code' => 401, 'message' => '账号或密码错误'], 401);
        }

        if ($platform->status !== 1) {
            return response()->json(['code' => 403, 'message' => '平台已被禁用'], 403);
        }

        $token = self::generateToken($platform->id);

        return response()->json([
            'code' => 0,
            'message' => '登录成功',
            'data' => [
                'token' => $token,
                'platform' => [
                    'id' => $platform->id,
                    'name' => $platform->name,
                    'login_account' => $platform->login_account,
                ],
            ],
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $platform = self::getForexPlatform($request);
        if (!$platform) {
            return response()->json(['code' => 401, 'message' => '未登录'], 401);
        }

        $request->validate([
            'old_password' => 'required|string',
            'new_password' => 'required|string|min:8|max:16',
        ]);

        if (!Hash::check($request->old_password, $platform->login_password)) {
            return response()->json(['code' => 1, 'message' => '原密码错误'], 400);
        }

        $platform->login_password = bcrypt($request->new_password);
        $platform->save();

        return response()->json(['code' => 0, 'message' => '密码修改成功']);
    }

    public function info(Request $request): JsonResponse
    {
        $platform = self::getForexPlatform($request);
        if (!$platform) {
            return response()->json(['code' => 401, 'message' => '未登录'], 401);
        }

        return response()->json([
            'code' => 0,
            'data' => [
                'id' => $platform->id,
                'name' => $platform->name,
                'login_account' => $platform->login_account,
                'wallet_address' => $platform->wallet_address,
                'tron_address' => $platform->tron_address,
                'pool_balance' => $platform->pool_balance,
                'status' => $platform->status,
            ],
        ]);
    }

    public static function getForexPlatform(Request $request): ?ForexPlatform
    {
        $token = $request->bearerToken();
        if (!$token) return null;

        $payload = self::parseToken($token);
        if (!$payload) return null;

        return ForexPlatform::find($payload['sub']);
    }
}
