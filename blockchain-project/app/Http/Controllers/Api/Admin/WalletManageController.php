<?php

namespace App\Http\Controllers\Api\Admin;

use App\Console\Commands\SyncForexKeys;
use App\Http\Controllers\Controller;
use App\Models\ForexPlatform;
use Elliptic\EC;
use kornrunner\Keccak;
use IEXBase\TronAPI\Support\Base58Check;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WalletManageController extends Controller
{
    /**
     * 从私钥推导 TRON 地址
     */
    private function deriveAddressFromPrivateKey(string $privateKey): string
    {
        $ec = new EC('secp256k1');
        $keyPair = $ec->keyFromPrivate($privateKey);
        $pubKey = $keyPair->getPublic()->encode('hex');
        // keccak256 去掉第一字节(04前缀) → 取后20字节 → 前缀41
        $hash = Keccak::hash(substr(hex2bin($pubKey), 1), 256);
        $hexAddress = '41' . substr($hash, 24);
        return Base58Check::encode($hexAddress, 0, false);
    }
    public function getPlatformWallet(): JsonResponse
    {
        $admin = auth('admin')->user();
        if (!in_array($admin->role, ['super_admin', 'admin'])) {
            return response()->json(['code' => 403, 'message' => '无权限'], 403);
        }

        return response()->json([
            'code' => 0,
            'data' => [
                'platform_address' => config('blockchain.tron.platform_address'),
            ],
        ]);
    }

    public function updatePlatformWallet(Request $request): JsonResponse
    {
        $admin = auth('admin')->user();
        if ($admin->role !== 'super_admin') {
            return response()->json(['code' => 403, 'message' => '仅超级管理员可操作'], 403);
        }

        if (!TwoFactorController::verify($request)) {
            return response()->json(['code' => 1, 'message' => '请输入正确的Google验证码']);
        }

        $request->validate([
            'address' => 'required|string|max:64',
            'private_key' => 'required|string|max:128',
        ]);

        try {
            $derivedAddress = $this->deriveAddressFromPrivateKey($request->private_key);
            if ($derivedAddress !== $request->address) {
                return response()->json([
                    'code' => 1,
                    'message' => '地址与私钥不匹配，请填写私钥对应的地址：' . $derivedAddress,
                ]);
            }
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => '私钥格式无效：' . $e->getMessage()]);
        }

        $envPath = base_path('.env');
        $envContent = file_get_contents($envPath);

        $envContent = preg_replace('/^TRON_PLATFORM_ADDRESS=.*/m', 'TRON_PLATFORM_ADDRESS=' . $request->address, $envContent);
        $envContent = preg_replace('/^TRON_PLATFORM_PRIVATE_KEY=.*/m', 'TRON_PLATFORM_PRIVATE_KEY=' . $request->private_key, $envContent);

        file_put_contents($envPath, $envContent);

        // 自动清除配置缓存，使新地址立即生效
        \Artisan::call('config:clear');

        Log::warning('Platform wallet updated by admin', [
            'admin_id' => $admin->id,
            'new_address' => $request->address,
        ]);

        // 即时推送平台私钥到 Java
        try {
            SyncForexKeys::pushKeyToJava($request->private_key, 'platform-admin-update');
        } catch (\Exception $e) {
            Log::error('Platform key push to Java failed', ['error' => $e->getMessage()]);
        }

        return response()->json(['code' => 0, 'message' => '平台钱包已更新']);
    }

    public function getForexWallets(): JsonResponse
    {
        $admin = auth('admin')->user();
        if (!in_array($admin->role, ['super_admin', 'admin'])) {
            return response()->json(['code' => 403, 'message' => '无权限'], 403);
        }

        $platforms = ForexPlatform::select('id', 'name', 'tron_address', 'wallet_address', 'status')
            ->orderByDesc('id')->get();

        return response()->json(['code' => 0, 'data' => $platforms]);
    }

    public function updateForexWallet(int $id, Request $request): JsonResponse
    {
        $admin = auth('admin')->user();
        if ($admin->role !== 'super_admin') {
            return response()->json(['code' => 403, 'message' => '仅超级管理员可操作'], 403);
        }

        if (!TwoFactorController::verify($request)) {
            return response()->json(['code' => 1, 'message' => '请输入正确的Google验证码']);
        }

        $request->validate([
            'tron_address' => 'required|string|max:64',
            'tron_private_key' => 'required|string|max:128',
            'wallet_address' => 'nullable|string|max:64',
        ]);

        try {
            $derivedAddress = $this->deriveAddressFromPrivateKey($request->tron_private_key);
            if ($derivedAddress !== $request->tron_address) {
                return response()->json([
                    'code' => 1,
                    'message' => '地址与私钥不匹配，请填写私钥对应的地址：' . $derivedAddress,
                ]);
            }
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => '私钥格式无效：' . $e->getMessage()]);
        }

        $platform = ForexPlatform::findOrFail($id);

        $oldAddress = $platform->tron_address;
        $platform->tron_address = $request->tron_address;
        $platform->tron_private_key = $request->tron_private_key;
        if ($request->filled('wallet_address')) {
            $platform->wallet_address = $request->wallet_address;
        }
        $platform->save();

        Log::warning('Forex platform wallet updated', [
            'admin_id' => $admin->id,
            'platform_id' => $id,
            'old_address' => $oldAddress,
            'new_address' => $request->tron_address,
        ]);

        // 即时推送外汇平台私钥到 Java
        try {
            SyncForexKeys::pushKeyToJava($request->tron_private_key, "forex#{$id}-admin-update");
        } catch (\Exception $e) {
            Log::error('Forex key push to Java failed', ['platform_id' => $id, 'error' => $e->getMessage()]);
        }

        return response()->json(['code' => 0, 'message' => '外汇平台钱包已更新']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $admin = auth('admin')->user();

        if ($admin->two_factor_enabled) {
            if (!TwoFactorController::verify($request)) {
                return response()->json(['code' => 1, 'message' => '请输入正确的Google验证码']);
            }
        }

        $request->validate([
            'old_password' => 'required|string',
            'new_password' => 'required|string|min:6|max:32',
        ]);

        if (!\Hash::check($request->old_password, $admin->password)) {
            return response()->json(['code' => 1, 'message' => '原密码错误']);
        }

        $admin->password = bcrypt($request->new_password);
        $admin->save();

        return response()->json(['code' => 0, 'message' => '密码修改成功']);
    }
}
