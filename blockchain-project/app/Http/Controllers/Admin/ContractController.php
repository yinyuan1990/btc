<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Web3\Web3;
use Web3\Contract;

class ContractController extends Controller
{
    private $web3;
    private $contract;
    private $contractAddress;

    public function __construct()
    {
        $this->contractAddress = config('blockchain.escrow_contract');
        
        // 只有在配置存在且ABI文件存在时才初始化Web3
        if ($this->contractAddress && file_exists(base_path('contracts/abi/USDTEscrow.json'))) {
            try {
                $this->web3 = new Web3(config('blockchain.rpc_url'));
                $abi = json_decode(file_get_contents(base_path('contracts/abi/USDTEscrow.json')), true);
                $this->contract = new Contract($this->web3->provider, $abi);
                $this->contract->at($this->contractAddress);
            } catch (\Exception $e) {
                // 初始化失败，保持为null
                $this->web3 = null;
                $this->contract = null;
            }
        }
    }

    /**
     * 获取合约概览
     */
    public function overview()
    {
        try {
            $contractAddress = config('blockchain.escrow_contract', '未部署');
            $platformWallet = config('blockchain.platform_wallet', '未配置');

            $Order = \App\Models\Escrow\EscrowOrder::class;
            $Merchant = \App\Models\Escrow\OtcMerchant::class;
            $Forex = \App\Models\ForexPlatform::class;

            $todayStart = now()->startOfDay()->toDateTimeString();

            // --- 全局汇总 ---
            $totalOrders = $Order::count();
            $completedOrders = $Order::where('status', $Order::STATUS_COMPLETED)->count();
            $lockedOrders = $Order::where('status', $Order::STATUS_LOCKED)->count();
            $totalLocked = $Order::where('status', $Order::STATUS_LOCKED)->sum('usdt_amount');
            $totalCompleted = $Order::where('status', $Order::STATUS_COMPLETED)->sum('usdt_amount');

            $totalMerchants = $Merchant::count();
            $activeMerchants = $Merchant::where('status', $Merchant::STATUS_ACTIVE)->count();
            $totalDepositAll = $Merchant::sum('deposit_amount');
            $totalDepositActive = $Merchant::where('status', $Merchant::STATUS_ACTIVE)->sum('deposit_amount');
            $totalDepositVerified = $Merchant::where('status', $Merchant::STATUS_ACTIVE)
                ->whereNotNull('deposit_tx_hash')
                ->where('deposit_tx_hash', '!=', '')
                ->sum('deposit_amount');
            $unverifiedCount = $Merchant::where('status', $Merchant::STATUS_ACTIVE)
                ->where(function ($q) {
                    $q->whereNull('deposit_tx_hash')->orWhere('deposit_tx_hash', '');
                })
                ->count();

            $totalForex = $Forex::count();
            $activeForex = $Forex::where('status', 1)->count();
            $totalPoolBalance = $Forex::sum('pool_balance');
            $totalPoolDeposited = $Forex::sum('total_deposited');

            // --- 承兑商今日统计（锁定=买单创建，放币=买单完成） ---
            $merchantTodayBase = $Order::where('created_at', '>=', $todayStart);

            $merchantLockCount = (clone $merchantTodayBase)
                ->where('order_type', $Order::TYPE_BUY)
                ->whereNotIn('status', [$Order::STATUS_PENDING])
                ->count();
            $merchantLockAmount = (clone $merchantTodayBase)
                ->where('order_type', $Order::TYPE_BUY)
                ->whereNotIn('status', [$Order::STATUS_PENDING])
                ->sum('usdt_amount');

            $merchantReleaseBase = $Order::where('completed_at', '>=', $todayStart)
                ->where('status', $Order::STATUS_COMPLETED);
            $merchantReleaseCount = (clone $merchantReleaseBase)->where('order_type', $Order::TYPE_BUY)->count();
            $merchantReleaseAmount = (clone $merchantReleaseBase)->where('order_type', $Order::TYPE_BUY)->sum('usdt_amount');
            $merchantTotalFee = (clone $merchantReleaseBase)->where('order_type', $Order::TYPE_BUY)->sum('fee');

            // --- 外汇平台今日统计 ---
            $forexTodayBase = $Order::where('created_at', '>=', $todayStart)
                ->whereNotNull('forex_platform_id');

            $forexBuyCount = (clone $forexTodayBase)->where('order_type', $Order::TYPE_BUY)->count();
            $forexBuyAmount = (clone $forexTodayBase)->where('order_type', $Order::TYPE_BUY)->sum('usdt_amount');
            $forexSellCount = (clone $forexTodayBase)->where('order_type', $Order::TYPE_SELL)->count();
            $forexSellAmount = (clone $forexTodayBase)->where('order_type', $Order::TYPE_SELL)->sum('usdt_amount');

            $forexCompletedBase = $Order::where('completed_at', '>=', $todayStart)
                ->where('status', $Order::STATUS_COMPLETED)
                ->whereNotNull('forex_platform_id');
            $forexCompletedCount = (clone $forexCompletedBase)->count();
            $forexCompletedAmount = (clone $forexCompletedBase)->sum('usdt_amount');
            $forexTotalFee = (clone $forexCompletedBase)->sum('fee');

            $forexDepositToday = \Illuminate\Support\Facades\DB::table('forex_pool_records')
                ->where('type', 'deposit')
                ->where('created_at', '>=', $todayStart)
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount),0) as amt')
                ->first();

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'contract_address' => $contractAddress,
                    'platform_wallet' => $platformWallet,
                    'rpc_url' => config('blockchain.rpc_url', '未配置'),
                    'is_deployed' => $contractAddress !== '未部署',
                    'statistics' => [
                        'total_orders' => $totalOrders,
                        'completed_orders' => $completedOrders,
                        'locked_orders' => $lockedOrders,
                        'total_locked' => $totalLocked,
                        'total_completed' => $totalCompleted,
                        'total_merchants' => $totalMerchants,
                        'active_merchants' => $activeMerchants,
                        'total_deposit' => $totalDepositActive,
                        'total_deposit_verified' => $totalDepositVerified,
                        'total_deposit_all' => $totalDepositAll,
                        'unverified_merchant_count' => $unverifiedCount,
                        'total_forex' => $totalForex,
                        'active_forex' => $activeForex,
                        'total_pool_balance' => $totalPoolBalance,
                        'total_pool_deposited' => $totalPoolDeposited,
                    ],
                    'today_stats' => [
                        'lock_count' => $merchantLockCount,
                        'lock_amount' => $merchantLockAmount,
                        'release_count' => $merchantReleaseCount,
                        'release_amount' => $merchantReleaseAmount,
                        'merchant_fee' => $merchantTotalFee,
                    ],
                    'forex_today_stats' => [
                        'buy_count' => $forexBuyCount,
                        'buy_amount' => $forexBuyAmount,
                        'sell_count' => $forexSellCount,
                        'sell_amount' => $forexSellAmount,
                        'completed_count' => $forexCompletedCount,
                        'completed_amount' => $forexCompletedAmount,
                        'total_fee' => $forexTotalFee,
                        'deposit_count' => $forexDepositToday->cnt ?? 0,
                        'deposit_amount' => $forexDepositToday->amt ?? 0,
                    ],
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取合约概览失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 获取交易记录
     */
    public function transactions(Request $request)
    {
        try {
            $query = \App\Models\Escrow\EscrowOrder::with(['member:id,username,phone', 'merchant:id,user_id'])
                ->orderBy('created_at', 'desc');

            // 筛选状态
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            // 筛选类型
            if ($request->filled('type')) {
                $query->where('order_type', $request->type);
            }

            // 筛选日期范围
            if ($request->filled('start_date')) {
                $query->where('created_at', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
            }

            // 分页
            $perPage = $request->get('per_page', 20);
            $orders = $query->paginate($perPage);

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'list' => $orders->items(),
                    'total' => $orders->total(),
                    'current_page' => $orders->currentPage(),
                    'per_page' => $orders->perPage(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取交易记录失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 锁定USDT
     */
    public function lockUSDT(Request $request)
    {
        // TODO: 实现锁定USDT逻辑
        // 这个操作应该由后端自动触发，而不是管理员手动操作
        
        return response()->json([
            'code' => 200,
            'message' => '功能开发中',
            'data' => null
        ]);
    }

    /**
     * 释放USDT
     */
    public function releaseUSDT(Request $request)
    {
        // TODO: 实现释放USDT逻辑
        // 这个操作应该在仲裁完成后自动触发
        
        return response()->json([
            'code' => 200,
            'message' => '功能开发中',
            'data' => null
        ]);
    }

    /**
     * 暂停合约
     */
    public function pause(Request $request)
    {
        // TODO: 实现暂停合约逻辑
        
        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'contract_pause',
            '暂停合约',
            $request
        );

        return response()->json([
            'code' => 200,
            'message' => '功能开发中',
            'data' => null
        ]);
    }

    /**
     * 恢复合约
     */
    public function unpause(Request $request)
    {
        // TODO: 实现恢复合约逻辑
        
        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'contract_unpause',
            '恢复合约',
            $request
        );

        return response()->json([
            'code' => 200,
            'message' => '功能开发中',
            'data' => null
        ]);
    }

    /**
     * 获取合约余额
     */
    private function getContractBalance()
    {
        // TODO: 实现获取合约余额逻辑
        return '0';
    }

    /**
     * 获取平台钱包地址
     */
    private function getPlatformWallet()
    {
        // TODO: 实现获取平台钱包地址逻辑
        return config('blockchain.platform_wallet');
    }

    /**
     * 检查合约是否暂停
     */
    private function isPaused()
    {
        // TODO: 实现检查合约暂停状态逻辑
        return false;
    }

    /**
     * 获取分润配置
     */
    private function getProfitShareConfig()
    {
        // TODO: 实现获取分润配置逻辑
        return [
            'addresses' => [],
            'rates' => [],
        ];
    }

    /**
     * 记录管理员操作日志
     */
    private function logAdminAction($adminId, $type, $content, $request, $oldData = null, $newData = null)
    {
        AdminLog::create([
            'admin_id' => $adminId,
            'type' => $type,
            'content' => $content,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'old_data' => $oldData ? json_encode($oldData) : null,
            'new_data' => $newData ? json_encode($newData) : null,
            'created_at' => now(),
        ]);
    }
}
