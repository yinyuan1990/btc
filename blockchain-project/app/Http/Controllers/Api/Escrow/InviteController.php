<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\EscrowOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InviteController extends Controller
{
    /**
     * 获取邀请信息（邀请码、统计）
     */
    public function info(): JsonResponse
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id;

        $directCount = User::where('referrer', $userId)->count();
        $isMerchant = OtcMerchant::where('user_id', $userId)
            ->where('status', OtcMerchant::STATUS_ACTIVE)->exists();

        return response()->json([
            'code' => 0,
            'data' => [
                'invite_code' => $user->invite_code ?? '',
                'direct_count' => $directCount,
                'is_merchant' => $isMerchant,
            ],
        ]);
    }

    /**
     * 我邀请的人列表
     */
    public function referrals(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id;
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 20);

        $query = User::where('referrer', $userId)
            ->select('user_id', 'username', 'phone', 'created_at');

        $total = $query->count();
        $list = $query->orderByDesc('created_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(function ($u) {
                $isMerchant = OtcMerchant::where('user_id', $u->user_id)
                    ->where('status', OtcMerchant::STATUS_ACTIVE)->exists();

                return [
                    'user_id' => $u->user_id,
                    'username' => $u->username,
                    'phone' => $u->phone ? substr($u->phone, 0, 3) . '****' . substr($u->phone, -4) : null,
                    'is_merchant' => $isMerchant,
                    'created_at' => $u->created_at ? $u->created_at->format('Y-m-d H:i') : null,
                ];
            });

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }
}
