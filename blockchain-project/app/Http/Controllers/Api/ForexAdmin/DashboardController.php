<?php

namespace App\Http\Controllers\Api\ForexAdmin;

use App\Http\Controllers\Controller;
use App\Models\ForexPlatform;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    private function getPlatformOrdersQuery(int $platformId)
    {
        return DB::table('escrow_orders')
            ->where('source', 'forex')
            ->whereExists(function ($q) use ($platformId) {
                $q->select(DB::raw(1))
                  ->from('forex_pool_records')
                  ->whereColumn('forex_pool_records.order_no', 'escrow_orders.order_no')
                  ->where('forex_pool_records.platform_id', $platformId);
            });
    }

    public function overview(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        $orders = $this->getPlatformOrdersQuery($platform->id);

        $totalOrders = (clone $orders)->count();
        $completedOrders = (clone $orders)->where('status', 3)->count();
        $pendingOrders = (clone $orders)->whereNotIn('status', [3, 4])->count();
        $totalVolume = (clone $orders)->where('status', 3)->sum('usdt_amount');

        $today = now()->startOfDay();
        $todayOrders = (clone $orders)->where('created_at', '>=', $today)->count();
        $todayVolume = (clone $orders)->where('status', 3)
            ->where('created_at', '>=', $today)->sum('usdt_amount');

        return response()->json([
            'code' => 0,
            'data' => [
                'pool_balance' => $platform->pool_balance ?? '0',
                'total_deposited' => $platform->total_deposited ?? '0',
                'total_orders' => $totalOrders,
                'completed_orders' => $completedOrders,
                'pending_orders' => $pendingOrders,
                'total_volume' => $totalVolume,
                'today_orders' => $todayOrders,
                'today_volume' => $todayVolume,
            ],
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        $query = $this->getPlatformOrdersQuery($platform->id);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('order_type')) {
            $query->where('order_type', $request->order_type);
        }
        if ($request->filled('order_no')) {
            $query->where('order_no', 'like', '%' . $request->order_no . '%');
        }
        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        $query->orderByDesc('created_at');
        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);
        $total = (clone $query)->count();
        $list = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $total,
            ],
        ]);
    }

    public function fundFlow(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        $query = DB::table('forex_pool_records')
            ->where('platform_id', $platform->id);

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        $query->orderByDesc('created_at');
        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);
        $total = (clone $query)->count();
        $list = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $total,
                'pool_balance' => $platform->pool_balance ?? '0',
            ],
        ]);
    }

    public function walletInfo(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        return response()->json([
            'code' => 0,
            'data' => [
                'wallet_address' => $platform->wallet_address,
                'tron_address' => $platform->tron_address,
                'pool_balance' => $platform->pool_balance ?? '0',
                'total_deposited' => $platform->total_deposited ?? '0',
            ],
        ]);
    }

    public function apiCredentials(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        return response()->json([
            'code' => 0,
            'data' => [
                'appid' => $platform->appid,
                'secret' => $platform->secret,
                'callback_url' => $platform->callback_url,
                'ip_whitelist' => $platform->ip_whitelist,
                'buy_fee_rate' => $platform->buy_fee_rate,
                'sell_fee_rate' => $platform->sell_fee_rate,
            ],
        ]);
    }

    public function submitWithdraw(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        $request->validate([
            'amount' => 'required|numeric|min:2',
        ]);

        if (!$platform->wallet_address) {
            return response()->json(['code' => 400, 'message' => '请先设置收款地址']);
        }

        $amount = $request->amount;
        $fee = $platform->withdraw_fee ?? '1.000000';

        if (bccomp($amount, $fee, 6) <= 0) {
            return response()->json(['code' => 400, 'message' => '提现金额必须大于手续费 ' . $fee . ' USDT']);
        }

        $actualAmount = bcsub($amount, $fee, 6);

        $pendingCount = DB::table('forex_withdrawals')
            ->where('platform_id', $platform->id)
            ->whereIn('status', [0, 1, 3])
            ->count();
        if ($pendingCount > 0) {
            return response()->json(['code' => 400, 'message' => '有提现申请正在处理中，请等待完成后再提交']);
        }

        if (bccomp($platform->pool_balance, $amount, 6) < 0) {
            return response()->json(['code' => 400, 'message' => '外汇池余额不足，当前余额: ' . $platform->pool_balance . ' USDT']);
        }

        DB::transaction(function () use ($platform, $amount, $fee, $actualAmount) {
            $p = ForexPlatform::lockForUpdate()->findOrFail($platform->id);
            if (bccomp($p->pool_balance, $amount, 6) < 0) {
                throw new \Exception('余额不足');
            }
            $p->pool_balance = bcsub($p->pool_balance, $amount, 6);
            $p->save();

            DB::table('forex_withdrawals')->insert([
                'platform_id' => $platform->id,
                'amount' => $amount,
                'fee' => $fee,
                'actual_amount' => $actualAmount,
                'to_address' => $p->wallet_address,
                'status' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('forex_pool_records')->insert([
                'platform_id' => $platform->id,
                'type' => 'withdraw_freeze',
                'amount' => $amount,
                'balance_after' => $p->pool_balance,
                'remark' => '提现冻结',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json(['code' => 0, 'message' => '提现申请已提交，等待审核']);
    }

    public function withdrawals(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        $query = DB::table('forex_withdrawals')
            ->where('platform_id', $platform->id)
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);
        $total = (clone $query)->count();
        $list = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $total,
                'pool_balance' => $platform->pool_balance ?? '0',
                'withdraw_fee' => $platform->withdraw_fee ?? '1.000000',
                'wallet_address' => $platform->wallet_address,
            ],
        ]);
    }

    public function updateWalletAddress(Request $request): JsonResponse
    {
        $platform = AuthController::getForexPlatform($request);
        if (!$platform) return response()->json(['code' => 401, 'message' => '未登录'], 401);

        $request->validate([
            'wallet_address' => 'required|string|max:64',
        ]);

        $platform->wallet_address = $request->wallet_address;
        $platform->save();

        return response()->json(['code' => 0, 'message' => '收款地址已更新']);
    }
}
