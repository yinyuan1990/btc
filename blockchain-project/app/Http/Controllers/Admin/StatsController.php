<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class StatsController extends Controller
{
    /**
     * 获取概览统计数据
     */
    public function overview(Request $request)
    {
        $timeRange = $request->input('time_range', '7d');
        
        $startDate = $this->getStartDate($timeRange);
        
        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'merchants_online' => $this->getMerchantsOnline(),
                'users_online' => $this->getUsersOnline(),
                'system_notifications' => $this->getSystemNotifications(),
                // C2C 统计
                'c2c' => [
                    'today_sell_orders' => $this->getTodayOrders(2, 'c2c'),
                    'today_buy_orders' => $this->getTodayOrders(1, 'c2c'),
                    'cumulative_total' => $this->getCumulativeTotal($startDate, 'c2c'),
                ],
                // 外汇平台统计
                'forex' => [
                    'today_sell_orders' => $this->getTodayOrders(2, 'forex'),
                    'today_buy_orders' => $this->getTodayOrders(1, 'forex'),
                    'cumulative_total' => $this->getCumulativeTotal($startDate, 'forex'),
                ],
                // 兼容旧前端
                'today_sell_orders' => $this->getTodayOrders(2),
                'today_buy_orders' => $this->getTodayOrders(1),
                'cumulative_total' => $this->getCumulativeTotal($startDate),
            ]
        ]);
    }
    
    /**
     * 获取承兑商在线人数
     */
    private function getMerchantsOnline()
    {
        $merchants = DB::table('otc_merchants')
            ->where('status', 1)
            ->pluck('user_id');

        $current = 0;
        foreach ($merchants as $uid) {
            if (Cache::has('user-is-online-' . $uid)) {
                $current++;
            }
        }

        return [
            'current' => $current,
            'total' => $merchants->count(),
        ];
    }

    private function getUsersOnline()
    {
        $users = DB::table('users')
            ->where('status', 1)
            ->pluck('user_id');

        $current = 0;
        foreach ($users as $uid) {
            if (Cache::has('user-is-online-' . $uid)) {
                $current++;
            }
        }

        return [
            'current' => $current,
            'total' => $users->count(),
        ];
    }
    
    /**
     * 获取系统通知
     */
    private function getSystemNotifications()
    {
        // 待处理申诉 - 使用escrow_orders表
        $pendingDisputes = DB::table('escrow_orders')
            ->where('status', 5) // 5=仲裁中
            ->count();

        // 待审核凭证 - 使用escrow_orders表
        $pendingProofs = DB::table('escrow_orders')
            ->where('status', 2) // 2=已付款
            ->count();

        return [
            'pending_disputes' => $pendingDisputes,
            'pending_proofs' => $pendingProofs
        ];
    }
    
    /**
     * 获取今日订单统计
     */
    private function getTodayOrders($orderType, $source = null)
    {
        $today = Carbon::today();

        $baseQuery = function () use ($orderType, $today, $source) {
            $q = DB::table('escrow_orders')
                ->where('order_type', $orderType)
                ->whereDate('created_at', $today);
            if ($source === 'forex') {
                $q->where('source', 'forex');
            } elseif ($source === 'c2c') {
                $q->where(function ($sub) {
                    $sub->whereNull('source')->orWhere('source', '')->orWhere('source', 'c2c');
                });
            }
            return $q;
        };

        $amount = $baseQuery()->sum('cny_amount');
        $successCount = $baseQuery()->where('status', 3)->count();
        $totalCount = $baseQuery()->count();

        $successRate = $totalCount > 0 ? ($successCount / $totalCount) * 100 : 0;

        return [
            'amount' => (float)$amount,
            'count' => $totalCount,
            'success_count' => $successCount,
            'success_rate' => round($successRate, 2),
        ];
    }
    
    /**
     * 获取累计总额
     */
    private function getCumulativeTotal($startDate, $source = null)
    {
        $baseQuery = function ($orderType) use ($startDate, $source) {
            $q = DB::table('escrow_orders')
                ->where('order_type', $orderType)
                ->where('status', 3);
            if ($startDate) {
                $q->where('created_at', '>=', $startDate);
            }
            if ($source === 'forex') {
                $q->where('source', 'forex');
            } elseif ($source === 'c2c') {
                $q->where(function ($sub) {
                    $sub->whereNull('source')->orWhere('source', '')->orWhere('source', 'c2c');
                });
            }
            return $q;
        };

        $sellAmount = $baseQuery(2)->sum('cny_amount');
        $buyAmount = $baseQuery(1)->sum('cny_amount');
        $sellCount = $baseQuery(2)->count();
        $buyCount = $baseQuery(1)->count();

        return [
            'sell_amount' => (float)$sellAmount,
            'buy_amount' => (float)$buyAmount,
            'sell_count' => $sellCount,
            'buy_count' => $buyCount,
        ];
    }
    
    /**
     * 根据时间范围获取开始日期
     */
    private function getStartDate($timeRange)
    {
        switch ($timeRange) {
            case '7d':
                return Carbon::now()->subDays(7);
            case '30d':
                return Carbon::now()->subDays(30);
            case 'all':
                return null;
            default:
                return Carbon::now()->subDays(7);
        }
    }
}
