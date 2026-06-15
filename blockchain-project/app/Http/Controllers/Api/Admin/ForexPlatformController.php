<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ForexPlatform;
use App\Models\Escrow\EscrowOrder;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\ForexKeySyncService;

class ForexPlatformController extends Controller
{
    public function list(Request $request): JsonResponse
    {
        $query = ForexPlatform::query();

        if ($request->filled('name')) {
            $query->where('name', 'like', '%' . $request->name . '%');
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $list = $query->orderByDesc('id')
            ->paginate($request->input('pageSize', 10));

        $items = $list->getCollection()->map(function ($item) {
            return [
                'id'              => $item->id,
                'name'            => $item->name,
                'appid'           => $item->appid,
                'callback_url'    => $item->callback_url,
                'wallet_address'  => $item->wallet_address,
                'tron_address'    => $item->tron_address,
                'pool_balance'    => $item->pool_balance,
                'total_deposited' => $item->total_deposited,
                'ip_whitelist'    => $item->ip_whitelist ?? [],
                'buy_fee_rate'    => $item->buy_fee_rate,
                'sell_fee_rate'   => $item->sell_fee_rate,
                'status'          => $item->status,
                'login_account'   => $item->login_account,
                'created_at'      => $item->created_at ? $item->created_at->format('Y-m-d H:i:s') : null,
            ];
        });

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $items,
                'total' => $list->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'name'           => 'required|string|max:64',
            'callback_url'   => 'nullable|url|max:255',
            'wallet_address' => 'required|string|max:64',
            'ip_whitelist'   => 'nullable|array',
            'buy_fee_rate'   => 'nullable|numeric|min:0|max:50',
            'sell_fee_rate'  => 'nullable|numeric|min:0|max:50',
        ], [
            'wallet_address.required' => '请填写外汇平台收款钱包地址（买U时USDT到账地址）',
        ]);

        $wallet = ForexPlatform::generateTronWallet();

        $loginAccount = 'forex_' . strtolower(\Illuminate\Support\Str::random(8));
        $loginPassword = \Illuminate\Support\Str::random(12);

        $platform = ForexPlatform::create([
            'name'             => $request->name,
            'appid'            => ForexPlatform::generateAppId(),
            'secret'           => ForexPlatform::generateSecret(),
            'callback_url'     => $request->callback_url,
            'wallet_address'   => $request->wallet_address ?: '',
            'tron_address'     => $wallet['address'],
            'tron_private_key' => $wallet['private_key'],
            'ip_whitelist'     => $request->ip_whitelist,
            'buy_fee_rate'     => $request->buy_fee_rate,
            'sell_fee_rate'    => $request->sell_fee_rate,
            'status'           => 1,
            'login_account'    => $loginAccount,
            'login_password'   => bcrypt($loginPassword),
        ]);

        Log::info('Forex platform created with TRON wallet', [
            'id' => $platform->id,
            'name' => $platform->name,
            'tron_address' => $wallet['address'],
        ]);

        ForexKeySyncService::syncPrivateKey($wallet['private_key']);

        return response()->json([
            'code' => 0,
            'message' => '创建成功',
            'data' => [
                'id'             => $platform->id,
                'appid'          => $platform->appid,
                'secret'         => $platform->secret,
                'tron_address'   => $wallet['address'],
                'login_account'  => $loginAccount,
                'login_password' => $loginPassword,
            ],
        ]);
    }

    public function update(int $id, Request $request): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);

        $request->validate([
            'name'           => 'sometimes|string|max:64',
            'callback_url'   => 'nullable|url|max:255',
            'wallet_address' => 'nullable|string|max:64',
            'ip_whitelist'   => 'nullable|array',
            'buy_fee_rate'   => 'nullable|numeric|min:0|max:50',
            'sell_fee_rate'  => 'nullable|numeric|min:0|max:50',
            'withdraw_fee'   => 'nullable|numeric|min:0|max:1000',
        ]);

        $fields = $request->only(['name', 'callback_url', 'wallet_address', 'ip_whitelist', 'buy_fee_rate', 'sell_fee_rate', 'withdraw_fee']);
        $platform->update($fields);

        if ($platform->tron_private_key) {
            ForexKeySyncService::syncPrivateKey($platform->tron_private_key);
        }

        return response()->json(['code' => 0, 'message' => '更新成功']);
    }

    public function toggleStatus(int $id): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);
        $platform->status = $platform->status === 1 ? 0 : 1;
        $platform->save();

        $statusText = $platform->status === 1 ? '启用' : '禁用';
        return response()->json(['code' => 0, 'message' => "已{$statusText}"]);
    }

    public function resetSecret(int $id): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);
        $newSecret = ForexPlatform::generateSecret();
        $platform->secret = $newSecret;
        $platform->save();

        Log::info('Forex platform secret reset', ['id' => $platform->id]);

        return response()->json([
            'code' => 0,
            'message' => '密钥已重置',
            'data' => ['secret' => $newSecret],
        ]);
    }

    public function resetLoginPassword(int $id): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);
        $newPassword = \Illuminate\Support\Str::random(12);
        $platform->login_password = bcrypt($newPassword);
        $platform->save();

        return response()->json([
            'code' => 0,
            'message' => '登录密码已重置',
            'data' => ['login_password' => $newPassword],
        ]);
    }

    public function detail(int $id): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'id'              => $platform->id,
                'name'            => $platform->name,
                'appid'           => $platform->appid,
                'secret'          => $platform->secret,
                'callback_url'    => $platform->callback_url,
                'wallet_address'  => $platform->wallet_address,
                'tron_address'    => $platform->tron_address,
                'pool_balance'    => $platform->pool_balance,
                'total_deposited' => $platform->total_deposited,
                'ip_whitelist'    => $platform->ip_whitelist ?? [],
                'buy_fee_rate'    => $platform->buy_fee_rate,
                'sell_fee_rate'   => $platform->sell_fee_rate,
                'withdraw_fee'    => $platform->withdraw_fee ?? '1.000000',
                'status'          => $platform->status,
                'created_at'      => $platform->created_at ? $platform->created_at->format('Y-m-d H:i:s') : null,
            ],
        ]);
    }

    /**
     * 充值到外汇池（链下模式: 外汇地址直接 TRC20 转账到平台钱包 + DB记账）
     * 不再经过合约 approve+depositForex
     */
    public function depositToPool(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
        ]);

        $lockKey = "forex_deposit_lock:{$id}";
        $lock = \Illuminate\Support\Facades\Cache::lock($lockKey, 120);

        if (!$lock->get()) {
            return response()->json(['code' => 429, 'message' => '该平台有充值操作正在进行中，请稍后再试']);
        }

        try {
            $platform = ForexPlatform::findOrFail($id);

            if (!$platform->tron_address || !$platform->tron_private_key) {
                return response()->json(['code' => 400, 'message' => '该平台未生成TRON钱包']);
            }

            $amount = $request->amount;
            $blockchain = BlockchainServiceFactory::create();
            $platformWallet = config('blockchain.tron.platform_address');

            // Step 1: 查询该地址的 USDT 余额
            $usdtBalance = $blockchain->getUSDTBalance($platform->tron_address);
            $usdtHuman = bcdiv($usdtBalance, '1000000', 6);
            if (bccomp($usdtHuman, $amount, 6) < 0) {
                return response()->json([
                    'code' => 400,
                    'message' => "USDT余额不足: 需要 {$amount}，当前 {$usdtHuman}",
                ]);
            }

            // Step 2: 从外汇地址直接 TRC20 转账到平台钱包（不经过合约）
            Log::info('Forex deposit(链下): 直接转账到平台钱包', ['platform_id' => $id, 'amount' => $amount, 'to' => $platformWallet]);
            $txHash = $blockchain->transferUsdtFrom(
                $platform->tron_address,
                $platform->tron_private_key,
                $platformWallet,
                $amount
            );

            // Step 3: DB 记账
            DB::transaction(function () use ($id, $amount, $txHash) {
                $p = ForexPlatform::lockForUpdate()->findOrFail($id);
                $p->pool_balance = bcadd($p->pool_balance, $amount, 6);
                $p->total_deposited = bcadd($p->total_deposited, $amount, 6);
                $p->save();

                DB::table('forex_pool_records')->insert([
                    'platform_id' => $id,
                    'type' => 'deposit',
                    'amount' => $amount,
                    'tx_hash' => $txHash,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            Log::info('Forex deposit(链下) success', [
                'platform_id' => $id,
                'amount' => $amount,
                'tx_hash' => $txHash,
            ]);

            return response()->json([
                'code' => 0,
                'message' => "成功充入 {$amount} USDT 到外汇池",
                'data' => [
                    'tx_hash' => $txHash,
                    'pool_balance' => bcadd($platform->pool_balance, $amount, 6),
                ],
            ]);

        } catch (\Exception $e) {
            Log::error('Forex deposit(链下) failed', ['id' => $id, 'error' => $e->getMessage()]);
            return response()->json(['code' => 500, 'message' => $e->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    /**
     * 查询外汇池信息（链下模式: DB为唯一数据源，链上仅查余额）
     */
    public function poolInfo(int $id): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);

        $data = [
            'tron_address'    => $platform->tron_address,
            'db_pool_balance' => $platform->pool_balance,
            'total_deposited' => $platform->total_deposited,
        ];

        if ($platform->tron_address) {
            try {
                $blockchain = BlockchainServiceFactory::create();
                $rawUsdt  = $blockchain->getUSDTBalance($platform->tron_address);
                $rawTrx   = $blockchain->getTRXBalance($platform->tron_address);
                $data['usdt_balance']        = $this->sunToToken($rawUsdt);
                $data['trx_balance']         = $this->sunToToken($rawTrx);
            } catch (\Exception $e) {
                $data['chain_error'] = $e->getMessage();
            }
        }

        return response()->json(['code' => 0, 'message' => 'success', 'data' => $data]);
    }

    /**
     * 外汇平台对账（按平台统计订单 + 资金）
     */
    public function reconciliation(int $id, Request $request): JsonResponse
    {
        $platform = ForexPlatform::findOrFail($id);

        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        // 该平台的所有订单
        $orderQuery = EscrowOrder::where('forex_platform_id', $id);
        if ($startDate) $orderQuery->where('created_at', '>=', $startDate . ' 00:00:00');
        if ($endDate) $orderQuery->where('created_at', '<=', $endDate . ' 23:59:59');

        // 买U统计
        $buyStats = (clone $orderQuery)->where('order_type', EscrowOrder::TYPE_BUY)->selectRaw('
            COUNT(*) as total_count,
            SUM(CASE WHEN status = 3 THEN 1 ELSE 0 END) as completed_count,
            SUM(CASE WHEN status = 4 THEN 1 ELSE 0 END) as cancelled_count,
            SUM(CASE WHEN status NOT IN (3,4) THEN 1 ELSE 0 END) as pending_count,
            COALESCE(SUM(CASE WHEN status = 3 THEN usdt_amount ELSE 0 END), 0) as completed_usdt,
            COALESCE(SUM(CASE WHEN status = 3 THEN cny_amount ELSE 0 END), 0) as completed_cny,
            COALESCE(SUM(CASE WHEN status = 3 THEN fee ELSE 0 END), 0) as total_fee
        ')->first();

        // 卖U统计
        $sellStats = (clone $orderQuery)->where('order_type', EscrowOrder::TYPE_SELL)->selectRaw('
            COUNT(*) as total_count,
            SUM(CASE WHEN status = 3 THEN 1 ELSE 0 END) as completed_count,
            SUM(CASE WHEN status = 4 THEN 1 ELSE 0 END) as cancelled_count,
            SUM(CASE WHEN status NOT IN (3,4) THEN 1 ELSE 0 END) as pending_count,
            COALESCE(SUM(CASE WHEN status = 3 THEN usdt_amount ELSE 0 END), 0) as completed_usdt,
            COALESCE(SUM(CASE WHEN status = 3 THEN cny_amount ELSE 0 END), 0) as completed_cny,
            COALESCE(SUM(CASE WHEN status = 3 THEN fee ELSE 0 END), 0) as total_fee
        ')->first();

        // 充值记录
        $depositRecords = DB::table('forex_pool_records')
            ->where('platform_id', $id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        // 最近订单明细（含出入地址和实际到账）
        $recentOrders = (clone $orderQuery)->orderByDesc('created_at')
            ->limit(50)
            ->get([
                'id', 'order_no', 'order_type', 'usdt_amount', 'cny_amount', 'price',
                'fee', 'actual_amount', 'status', 'forex_order_id', 'forex_wallet',
                'merchant_id', 'chain_tx_hash', 'created_at', 'completed_at',
            ])
            ->map(function ($o) use ($platform) {
                $arr = $o->toArray();

                // order_type=1(买U): 外汇平台发起买U → 承兑商卖U给外汇平台
                // order_type=2(卖U): 外汇平台发起卖U → 承兑商从外汇平台买U
                if ($o->order_type === EscrowOrder::TYPE_BUY) {
                    $arr['type_label'] = '外汇平台买入U';
                    $arr['forex_action'] = '买入 USDT';
                    $arr['merchant_action'] = '卖出 USDT';
                    $arr['from_label'] = '承兑商保证金';
                    $arr['to_label'] = '外汇平台池';
                    $arr['to_address'] = $o->forex_wallet ?: $platform->wallet_address;
                    $arr['flow_desc'] = '外汇平台买入USDT，USDT从承兑商保证金→外汇平台池';
                } else {
                    $arr['type_label'] = '外汇平台卖出U';
                    $arr['forex_action'] = '卖出 USDT';
                    $arr['merchant_action'] = '买入 USDT';
                    $arr['from_label'] = '外汇平台池';
                    $arr['to_label'] = '承兑商保证金';
                    $arr['from_address'] = $platform->tron_address;
                    $arr['flow_desc'] = '外汇平台卖出USDT，USDT从外汇池→承兑商保证金(DB记账)';
                }

                // 获取承兑商名称
                $merchant = \App\Models\Escrow\OtcMerchant::with('user:user_id,username')->find($o->merchant_id);
                $arr['merchant_name'] = $merchant && $merchant->user ? $merchant->user->username : '-';

                // 标注链上哈希类型
                if ($o->chain_tx_hash) {
                    $isCancelled = $o->status === EscrowOrder::STATUS_CANCELLED;
                    $isCompleted = $o->status === EscrowOrder::STATUS_COMPLETED;
                    if ($isCancelled) {
                        $arr['tx_type'] = 'lock';
                        $arr['tx_type_label'] = '锁定(已退回)';
                    } elseif ($isCompleted) {
                        $arr['tx_type'] = 'release';
                        $arr['tx_type_label'] = '释放';
                    } else {
                        $arr['tx_type'] = 'lock';
                        $arr['tx_type_label'] = '锁定';
                    }
                }

                return $arr;
            });

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'platform' => [
                    'id' => $platform->id,
                    'name' => $platform->name,
                    'wallet_address' => $platform->wallet_address,
                    'tron_address' => $platform->tron_address,
                    'pool_balance' => $platform->pool_balance,
                    'total_deposited' => $platform->total_deposited,
                ],
                'buy_stats' => $buyStats,
                'sell_stats' => $sellStats,
                'deposit_records' => $depositRecords,
                'recent_orders' => $recentOrders,
            ],
        ]);
    }

    /**
     * 所有外汇平台汇总对账
     */
    public function reconciliationSummary(Request $request): JsonResponse
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $platforms = ForexPlatform::all();
        $summary = [];

        foreach ($platforms as $p) {
            $orderQuery = EscrowOrder::where('forex_platform_id', $p->id);
            if ($startDate) $orderQuery->where('created_at', '>=', $startDate . ' 00:00:00');
            if ($endDate) $orderQuery->where('created_at', '<=', $endDate . ' 23:59:59');

            $stats = (clone $orderQuery)->selectRaw('
                COUNT(*) as total_orders,
                SUM(CASE WHEN status = 3 THEN 1 ELSE 0 END) as completed_orders,
                SUM(CASE WHEN order_type = 1 AND status = 3 THEN usdt_amount ELSE 0 END) as buy_usdt,
                SUM(CASE WHEN order_type = 1 AND status = 3 THEN cny_amount ELSE 0 END) as buy_cny,
                SUM(CASE WHEN order_type = 2 AND status = 3 THEN usdt_amount ELSE 0 END) as sell_usdt,
                SUM(CASE WHEN order_type = 2 AND status = 3 THEN cny_amount ELSE 0 END) as sell_cny,
                COALESCE(SUM(CASE WHEN status = 3 THEN fee ELSE 0 END), 0) as total_fee
            ')->first();

            $summary[] = [
                'id' => $p->id,
                'name' => $p->name,
                'status' => $p->status,
                'pool_balance' => $p->pool_balance,
                'total_deposited' => $p->total_deposited,
                'total_orders' => (int)($stats->total_orders ?? 0),
                'completed_orders' => (int)($stats->completed_orders ?? 0),
                'buy_usdt' => $stats->buy_usdt ?? '0',
                'buy_cny' => $stats->buy_cny ?? '0',
                'sell_usdt' => $stats->sell_usdt ?? '0',
                'sell_cny' => $stats->sell_cny ?? '0',
                'total_fee' => $stats->total_fee ?? '0',
            ];
        }

        return response()->json(['code' => 0, 'message' => 'success', 'data' => $summary]);
    }

    public function withdrawList(Request $request): JsonResponse
    {
        $query = DB::table('forex_withdrawals as w')
            ->join('forex_platforms as p', 'w.platform_id', '=', 'p.id')
            ->select('w.*', 'p.name as platform_name');

        if ($request->filled('status')) {
            $query->where('w.status', $request->status);
        }
        if ($request->filled('platform_id')) {
            $query->where('w.platform_id', $request->platform_id);
        }

        $query->orderByDesc('w.created_at');
        $perPage = (int) $request->input('per_page', 20);
        $page = (int) $request->input('page', 1);
        $total = (clone $query)->count();
        $list = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        return response()->json(['code' => 0, 'data' => ['list' => $list, 'total' => $total]]);
    }

    public function withdrawApprove(int $id, Request $request): JsonResponse
    {
        $record = DB::table('forex_withdrawals')->where('id', $id)->first();
        if (!$record) return response()->json(['code' => 404, 'message' => '记录不存在']);
        if ($record->status !== 0) return response()->json(['code' => 400, 'message' => '该记录不是待审核状态']);

        $lockKey = "forex_withdraw_approve:{$id}";
        $lock = \Illuminate\Support\Facades\Cache::lock($lockKey, 180);
        if (!$lock->get()) {
            return response()->json(['code' => 429, 'message' => '正在处理中，请勿重复操作']);
        }

        try {
            DB::table('forex_withdrawals')->where('id', $id)->update([
                'status' => 3,
                'reviewed_by' => $request->input('admin_id', 0),
                'reviewed_at' => now(),
                'admin_remark' => $request->input('remark', ''),
                'updated_at' => now(),
            ]);

            $platform = ForexPlatform::findOrFail($record->platform_id);
            $blockchain = BlockchainServiceFactory::create();

            Log::info('Forex withdraw: 链上转账', [
                'withdraw_id' => $id,
                'platform_id' => $record->platform_id,
                'actual_amount' => $record->actual_amount,
                'to' => $record->to_address,
            ]);

            $txHash = $blockchain->transferUsdt($record->to_address, (string) $record->actual_amount);

            DB::transaction(function () use ($id, $txHash, $record) {
                DB::table('forex_withdrawals')->where('id', $id)->update([
                    'status' => 4,
                    'tx_hash' => $txHash,
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('forex_pool_records')->insert([
                    'platform_id' => $record->platform_id,
                    'type' => 'withdraw',
                    'amount' => $record->amount,
                    'tx_hash' => $txHash,
                    'remark' => '提现完成，手续费: ' . $record->fee . ' USDT',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            Log::info('Forex withdraw success', ['withdraw_id' => $id, 'tx_hash' => $txHash]);

            return response()->json(['code' => 0, 'message' => '审核通过，转账成功', 'data' => ['tx_hash' => $txHash]]);

        } catch (\Exception $e) {
            Log::error('Forex withdraw failed', ['id' => $id, 'error' => $e->getMessage()]);

            DB::table('forex_withdrawals')->where('id', $id)->update([
                'status' => 5,
                'admin_remark' => '转账失败: ' . $e->getMessage(),
                'updated_at' => now(),
            ]);

            DB::transaction(function () use ($record) {
                $p = ForexPlatform::lockForUpdate()->findOrFail($record->platform_id);
                $p->pool_balance = bcadd($p->pool_balance, $record->amount, 6);
                $p->save();

                DB::table('forex_pool_records')->insert([
                    'platform_id' => $record->platform_id,
                    'type' => 'withdraw_refund',
                    'amount' => $record->amount,
                    'balance_after' => $p->pool_balance,
                    'remark' => '提现失败退回',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

            return response()->json(['code' => 500, 'message' => '转账失败: ' . $e->getMessage()]);
        } finally {
            $lock->release();
        }
    }

    public function withdrawReject(int $id, Request $request): JsonResponse
    {
        $record = DB::table('forex_withdrawals')->where('id', $id)->first();
        if (!$record) return response()->json(['code' => 404, 'message' => '记录不存在']);
        if ($record->status !== 0) return response()->json(['code' => 400, 'message' => '该记录不是待审核状态']);

        DB::transaction(function () use ($id, $record, $request) {
            DB::table('forex_withdrawals')->where('id', $id)->update([
                'status' => 2,
                'reviewed_by' => $request->input('admin_id', 0),
                'reviewed_at' => now(),
                'admin_remark' => $request->input('remark', ''),
                'updated_at' => now(),
            ]);

            $p = ForexPlatform::lockForUpdate()->findOrFail($record->platform_id);
            $p->pool_balance = bcadd($p->pool_balance, $record->amount, 6);
            $p->save();

            DB::table('forex_pool_records')->insert([
                'platform_id' => $record->platform_id,
                'type' => 'withdraw_refund',
                'amount' => $record->amount,
                'balance_after' => $p->pool_balance,
                'remark' => '提现驳回退回',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return response()->json(['code' => 0, 'message' => '已驳回，金额已退回外汇池']);
    }

    public function updateWithdrawFee(int $id, Request $request): JsonResponse
    {
        $request->validate(['withdraw_fee' => 'required|numeric|min:0']);
        $platform = ForexPlatform::findOrFail($id);
        $platform->withdraw_fee = $request->withdraw_fee;
        $platform->save();
        return response()->json(['code' => 0, 'message' => '提现手续费已更新']);
    }

    private function sunToToken($sun): float
    {
        $n = (float) $sun;
        return $n ? round($n / 1000000, 6) : 0;
    }
}
