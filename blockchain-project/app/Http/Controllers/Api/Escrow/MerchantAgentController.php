<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\EscrowOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MerchantAgentController extends Controller
{
    /**
     * 代理统计概览
     */
    public function stats(): JsonResponse
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id;

        $directIds = User::where('referrer', $userId)->pluck('user_id')->toArray();
        $level2Ids = [];
        if (!empty($directIds)) {
            $level2Ids = User::whereIn('referrer', $directIds)->pluck('user_id')->toArray();
        }

        $allIds = array_merge($directIds, $level2Ids);

        $directMerchantCount = OtcMerchant::whereIn('user_id', $directIds)
            ->where('status', OtcMerchant::STATUS_ACTIVE)->count();

        $totalVolume = '0';
        if (!empty($allIds)) {
            $totalVolume = EscrowOrder::where('status', EscrowOrder::STATUS_COMPLETED)
                ->where(function ($q) use ($allIds) {
                    $q->whereIn('member_id', $allIds)
                      ->orWhereIn('merchant_id', function ($sq) use ($allIds) {
                          $sq->select('id')->from('otc_merchants')->whereIn('user_id', $allIds);
                      });
                })
                ->sum('usdt_amount');
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'direct_count' => count($directIds),
                'level2_count' => count($level2Ids),
                'total_count' => count($allIds),
                'direct_merchant_count' => $directMerchantCount,
                'total_volume' => round((float) $totalVolume, 2),
                'invite_code' => $user->invite_code ?? '',
            ],
        ]);
    }

    /**
     * 下级列表（支持层级钻取）
     */
    public function referrals(Request $request): JsonResponse
    {
        $user = auth('api')->user();
        $userId = $user->user_id ?? $user->id;
        $parentId = $request->input('parent_id', $userId);
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 20);

        $query = User::where('referrer', $parentId)
            ->select('user_id', 'username', 'phone', 'created_at');

        $total = $query->count();
        $users = $query->orderByDesc('created_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        $list = $users->map(function ($u) {
            $isMerchant = OtcMerchant::where('user_id', $u->user_id)
                ->where('status', OtcMerchant::STATUS_ACTIVE)->exists();

            $subCount = User::where('referrer', $u->user_id)->count();

            $orderStats = EscrowOrder::where('status', EscrowOrder::STATUS_COMPLETED)
                ->where(function ($q) use ($u) {
                    $q->where('member_id', $u->user_id)
                      ->orWhereIn('merchant_id', function ($sq) use ($u) {
                          $sq->select('id')->from('otc_merchants')->where('user_id', $u->user_id);
                      });
                })
                ->selectRaw('COUNT(*) as order_count, COALESCE(SUM(usdt_amount), 0) as total_volume')
                ->first();

            return [
                'user_id' => $u->user_id,
                'username' => $u->username,
                'phone' => $u->phone ? substr($u->phone, 0, 3) . '****' . substr($u->phone, -4) : null,
                'is_merchant' => $isMerchant,
                'sub_count' => $subCount,
                'order_count' => (int) ($orderStats->order_count ?? 0),
                'total_volume' => round((float) ($orderStats->total_volume ?? 0), 2),
                'created_at' => $u->created_at ? $u->created_at->format('Y-m-d H:i') : null,
            ];
        });

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'parent_id' => (int) $parentId,
            ],
        ]);
    }
}
