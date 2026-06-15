<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\OtcMerchant;
use App\Models\User;
use App\Services\Blockchain\BlockchainServiceFactory;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 运营后台 - 承兑商管理控制器
 */
class MerchantManageController extends Controller
{
    /**
     * 承兑商列表
     * GET /api/admin/merchant/list
     */
    public function list(Request $request): JsonResponse
    {
        $query = OtcMerchant::with('user:user_id,username,phone,email')
            ->orderByDesc('created_at');

        if ($request->has('status') && $request->status !== '') {
            $query->where('status', $request->status);
        }
        if ($request->has('kyc_status')) {
            $query->where('kyc_status', $request->kyc_status);
        }
        if ($request->has('is_general_agent') && $request->is_general_agent !== '') {
            $query->where('is_general_agent', (int) $request->is_general_agent);
        }
        if ($keyword = $request->input('keyword')) {
            $userIds = User::where('username', 'like', "%{$keyword}%")
                ->orWhere('phone', 'like', "%{$keyword}%")
                ->orWhere('email', 'like', "%{$keyword}%")
                ->pluck('user_id');
            $query->whereIn('user_id', $userIds);
        }

        $perPage = (int) $request->input('per_page', 20);
        $merchants = $query->paginate($perPage);

        // 批量获取上级推荐人
        $mUserIds = collect($merchants->items())->pluck('user_id')->filter()->unique()->values()->all();
        $userPidMap = [];
        $parentMap = [];
        if (!empty($mUserIds)) {
            $usersWithPid = User::whereIn('user_id', $mUserIds)->get(['user_id', 'pid']);
            foreach ($usersWithPid as $u) { $userPidMap[$u->user_id] = $u->pid; }
            $pids = array_filter(array_unique(array_values($userPidMap)));
            if (!empty($pids)) {
                $parents = User::whereIn('user_id', $pids)->get(['user_id', 'username', 'phone']);
                foreach ($parents as $p) { $parentMap[$p->user_id] = $p; }
            }
        }

        $list = collect($merchants->items())->map(function ($m) use ($parentMap, $userPidMap) {
            // 只有买单锁定保证金（卖单是承兑商收U，不占保证金）
            $locked = \App\Models\Escrow\EscrowOrder::where('merchant_id', $m->id)
                ->where('order_type', \App\Models\Escrow\EscrowOrder::TYPE_BUY)
                ->whereNotIn('status', [
                    \App\Models\Escrow\EscrowOrder::STATUS_COMPLETED,
                    \App\Models\Escrow\EscrowOrder::STATUS_CANCELLED,
                ])
                ->sum('usdt_amount');
            $available = bcsub((string)$m->deposit_amount, (string)$locked, 6);
            if (bccomp($available, '0', 6) < 0) {
                $available = '0.000000';
            }

            $completedCount = \App\Models\Escrow\EscrowOrder::where('merchant_id', $m->id)
                ->where('status', \App\Models\Escrow\EscrowOrder::STATUS_COMPLETED)
                ->count();
            $totalFee = \App\Models\Escrow\EscrowOrder::where('merchant_id', $m->id)
                ->where('status', \App\Models\Escrow\EscrowOrder::STATUS_COMPLETED)
                ->sum('fee');

            $sellListing = \App\Models\Escrow\MerchantListing::where('merchant_id', $m->id)
                ->where('type', \App\Models\Escrow\MerchantListing::TYPE_SELL)
                ->where('status', 1)
                ->first();

            $arr = $m->toArray();
            $arr['locked_amount'] = $locked;
            $arr['available_amount'] = $available;
            $arr['sell_available'] = $sellListing ? $sellListing->available_amount : null;
            $arr['completed_orders'] = $completedCount;
            $arr['total_fee'] = $totalFee;
            $arr['is_online'] = $m->user ? Cache::has('user-is-online-' . $m->user_id) : false;
            $arr['freeze_until'] = $m->freeze_until;

            // 上级推荐人
            $pid = $userPidMap[$m->user_id] ?? null;
            $parent = $pid ? ($parentMap[$pid] ?? null) : null;
            $arr['referrer_name'] = $parent ? $parent->username : null;
            $arr['referrer_phone'] = $parent ? $parent->phone : null;

            return $arr;
        });

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $merchants->total(),
                'current_page' => $merchants->currentPage(),
                'per_page' => $merchants->perPage(),
                'last_page' => $merchants->lastPage(),
            ],
        ]);
    }

    /**
     * 承兑商详情
     * GET /api/admin/merchant/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $merchant = OtcMerchant::with([
            'user:user_id,username,phone',
            'listings',
            'orders' => function ($q) {
                $q->orderByDesc('created_at')->limit(10);
            }
        ])->findOrFail($id);

        return response()->json([
            'code' => 0,
            'data' => $merchant,
        ]);
    }

    /**
     * 审核承兑商
     * POST /api/admin/merchant/{id}/approve
     *
     * 方案B：审核通过时，后端自动用平台私钥调用合约 approve() + depositMerchant()，
     * 把承兑商交到平台钱包的保证金存入合约池（记在平台地址名下，DB 追踪每个承兑商）。
     */
    public function approve(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'approved' => 'required|boolean',
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            $merchant = OtcMerchant::findOrFail($id);

            if ($request->approved) {
                $merchant->status = OtcMerchant::STATUS_ACTIVE;
                $merchant->kyc_status = OtcMerchant::KYC_VERIFIED;
                $merchant->global_switch_status = 1;

                User::where('user_id', $merchant->user_id)
                    ->update(['user_identity' => 2]);

                $merchant->admin_note = $request->reason;
                $merchant->save();

                $depositAmount = (string) $merchant->deposit_amount;
                if (bccomp($depositAmount, '0', 6) > 0) {
                    $existsRecord = \App\Models\DepositRecord::where('user_id', $merchant->user_id)
                        ->where('tx_hash', $merchant->deposit_tx_hash)
                        ->exists();
                    if (!$existsRecord) {
                        \App\Models\DepositRecord::create([
                            'user_id'    => $merchant->user_id,
                            'chain'      => 'TRC20',
                            'tx_hash'    => $merchant->deposit_tx_hash ?: '',
                            'from_address' => $merchant->wallet_address ?: '',
                            'to_address' => (string) config('blockchain.tron.platform_address'),
                            'amount'     => $depositAmount,
                            'status'     => \App\Models\DepositRecord::STATUS_CONFIRMED,
                            'chain_verified' => 1,
                            'confirmed_at' => now(),
                        ]);
                    }

                    $existsLog = \App\Models\Escrow\AssetLog::where('user_id', $merchant->user_id)
                        ->where('asset_type', 'DEPOSIT')
                        ->where('change_type', 'DEPOSIT_IN')
                        ->where('amount', $depositAmount)
                        ->where('remark', '承兑商申请-保证金充值')
                        ->exists();
                    if (!$existsLog) {
                        \App\Models\Escrow\AssetLog::create([
                            'user_id'        => $merchant->user_id,
                            'asset_type'     => 'DEPOSIT',
                            'change_type'    => 'DEPOSIT_IN',
                            'amount'         => $depositAmount,
                            'before_balance' => '0.000000',
                            'after_balance'  => $depositAmount,
                            'remark'         => '承兑商申请-保证金充值',
                        ]);
                    }
                }

                Log::info('承兑商审核通过(链下模式)', ['merchant_id' => $merchant->id, 'deposit' => $merchant->deposit_amount]);

                return response()->json([
                    'code' => 0,
                    'message' => '审核通过',
                ]);
            } else {
                $merchant->status = OtcMerchant::STATUS_REJECTED;

                User::where('user_id', $merchant->user_id)
                    ->update(['user_identity' => 1]);

                $merchant->admin_note = $request->reason;
                $merchant->save();

                return response()->json([
                    'code' => 0,
                    'message' => '审核拒绝',
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 将保证金从平台钱包充入 Escrow 合约的商户池
     * 步骤：USDT.approve(escrow, amount) → Escrow.depositMerchant(amount)
     * 失败不阻断审核流程，仅记录日志（可后续手动补充）
     */
    private function depositToContract(string $amount, int $merchantId): array
    {
        $result = ['approve' => null, 'deposit' => null, 'success' => false];

        try {
            $blockchain = BlockchainServiceFactory::create();

            Log::info('合约充值: Step1 approve USDT', ['merchant_id' => $merchantId, 'amount' => $amount]);
            $approveResult = $blockchain->approveUsdtToEscrow($amount);
            $result['approve'] = $approveResult;

            if (!$approveResult['success']) {
                Log::error('合约充值: approve 失败', ['merchant_id' => $merchantId, 'error' => $approveResult['error']]);
                return $result;
            }

            Log::info('合约充值: Step2 depositMerchant', ['merchant_id' => $merchantId, 'amount' => $amount]);
            $depositResult = $blockchain->depositMerchantPool($amount);
            $result['deposit'] = $depositResult;

            if ($depositResult['success']) {
                $result['success'] = true;
                Log::info('合约充值成功', [
                    'merchant_id' => $merchantId,
                    'amount' => $amount,
                    'approve_tx' => $approveResult['txHash'],
                    'deposit_tx' => $depositResult['txHash'],
                ]);
            } else {
                Log::error('合约充值: depositMerchant 失败', ['merchant_id' => $merchantId, 'error' => $depositResult['error']]);
            }
        } catch (\Exception $e) {
            Log::error('合约充值异常', ['merchant_id' => $merchantId, 'error' => $e->getMessage()]);
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * 冻结承兑商（有期限）
     * POST /api/admin/merchant/{id}/freeze
     */
    public function freeze(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:500',
            'days'   => 'required|integer|min:1|max:3650',
        ]);

        try {
            return DB::transaction(function () use ($id, $request) {
                $merchant = OtcMerchant::lockForUpdate()->findOrFail($id);

                if ($merchant->status !== OtcMerchant::STATUS_ACTIVE) {
                    return response()->json(['code' => 1, 'message' => '只能冻结正常状态的承兑商'], 400);
                }

                $days = (int) $request->days;
                $merchant->status = OtcMerchant::STATUS_FROZEN;
                $merchant->freeze_until = Carbon::now()->addDays($days);
                $merchant->global_switch_status = 0;
                $merchant->admin_note = $request->reason;
                $merchant->save();

                \App\Models\Escrow\MerchantListing::where('merchant_id', $merchant->id)
                    ->where('status', \App\Models\Escrow\MerchantListing::STATUS_ACTIVE)
                    ->update(['status' => \App\Models\Escrow\MerchantListing::STATUS_INACTIVE]);

                // 同步冻结用户账号
                User::where('user_id', $merchant->user_id)->update([
                    'status' => User::user_status_freeze,
                    'freeze_until' => $merchant->freeze_until,
                    'freeze_reason' => $request->reason,
                ]);

                return response()->json([
                    'code' => 0,
                    'message' => "已冻结{$days}天（挂单已全部停用）",
                ]);
            });
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * 封禁承兑商（永久）
     * POST /api/admin/merchant/{id}/ban
     */
    public function ban(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            return DB::transaction(function () use ($id, $request) {
                $merchant = OtcMerchant::lockForUpdate()->findOrFail($id);

                if ($merchant->status === OtcMerchant::STATUS_BANNED) {
                    return response()->json(['code' => 1, 'message' => '承兑商已被封禁'], 400);
                }

                $merchant->status = OtcMerchant::STATUS_BANNED;
                $merchant->freeze_until = null;
                $merchant->global_switch_status = 0;
                $merchant->admin_note = $request->reason;
                $merchant->save();

                \App\Models\Escrow\MerchantListing::where('merchant_id', $merchant->id)
                    ->where('status', \App\Models\Escrow\MerchantListing::STATUS_ACTIVE)
                    ->update(['status' => \App\Models\Escrow\MerchantListing::STATUS_INACTIVE]);

                // 同步封禁用户账号
                User::where('user_id', $merchant->user_id)->update([
                    'status' => User::user_status_banned,
                    'freeze_until' => null,
                    'freeze_reason' => $request->reason,
                ]);

                return response()->json([
                    'code' => 0,
                    'message' => '已封禁（挂单已全部停用）',
                ]);
            });
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * 解冻/解禁承兑商
     * POST /api/admin/merchant/{id}/unfreeze
     */
    public function unfreeze(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        try {
            return DB::transaction(function () use ($id, $request) {
                $merchant = OtcMerchant::lockForUpdate()->findOrFail($id);

                if (!in_array($merchant->status, [OtcMerchant::STATUS_FROZEN, OtcMerchant::STATUS_BANNED])) {
                    return response()->json(['code' => 1, 'message' => '该承兑商无需解封'], 400);
                }

                $merchant->status = OtcMerchant::STATUS_ACTIVE;
                $merchant->freeze_until = null;
                $merchant->global_switch_status = 0;
                $merchant->admin_note = $request->input('reason', '管理员解封');
                $merchant->save();

                // 同步解封用户账号
                User::where('user_id', $merchant->user_id)
                    ->whereIn('status', [User::user_status_freeze, User::user_status_banned])
                    ->update([
                        'status' => User::user_status_normal,
                        'freeze_until' => null,
                        'freeze_reason' => null,
                    ]);

                return response()->json([
                    'code' => 0,
                    'message' => '已解封（承兑商需手动开启接单开关）',
                ]);
            });
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * 冻结/解冻承兑商（兼容旧接口）
     * POST /api/admin/merchant/{id}/toggle-freeze
     */
    public function toggleFreeze(int $id, Request $request): JsonResponse
    {
        $merchant = OtcMerchant::findOrFail($id);
        if (in_array($merchant->status, [OtcMerchant::STATUS_FROZEN, OtcMerchant::STATUS_BANNED])) {
            return $this->unfreeze($id, $request);
        }
        $request->merge(['days' => $request->input('days', 30)]);
        return $this->freeze($id, $request);
    }

    /**
     * 设置承兑商费率
     * POST /api/admin/merchant/{id}/fee-rate
     */
    public function updateFeeRate(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'buy_fee_rate'  => 'nullable|numeric|min:0|max:50',
            'sell_fee_rate' => 'nullable|numeric|min:0|max:50',
        ]);

        $merchant = OtcMerchant::findOrFail($id);
        $merchant->buy_fee_rate = $request->buy_fee_rate;
        $merchant->sell_fee_rate = $request->sell_fee_rate;
        $merchant->save();

        return response()->json([
            'code' => 0,
            'message' => '费率已更新',
            'data' => [
                'buy_fee_rate'  => $merchant->buy_fee_rate,
                'sell_fee_rate' => $merchant->sell_fee_rate,
            ],
        ]);
    }

    /**
     * 承兑商统计
     * GET /api/admin/merchant/stats
     */
    public function stats(): JsonResponse
    {
        $stats = [
            'total_count' => OtcMerchant::count(),
            'active_count' => OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)->count(),
            'frozen_count' => OtcMerchant::where('status', OtcMerchant::STATUS_FROZEN)->count(),
            'pending_count' => OtcMerchant::where('status', OtcMerchant::STATUS_PENDING)->count(),
            'total_deposit' => OtcMerchant::sum('deposit_amount'),
        ];

        return response()->json([
            'code' => 0,
            'data' => $stats,
        ]);
    }

    /**
     * 指定/取消总代理
     * POST /api/admin/merchant/{id}/set-general-agent
     *
     * 验证规则：总代理之间必须平级，不能存在 referrer 上下级关系
     */
    public function setGeneralAgent(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'enabled' => 'required|boolean',
        ]);

        $enabled = $request->boolean('enabled');

        try {
            return DB::transaction(function () use ($id, $enabled) {
                $merchant = OtcMerchant::lockForUpdate()->findOrFail($id);

                if ($merchant->status !== OtcMerchant::STATUS_ACTIVE) {
                    return response()->json([
                        'code' => 1,
                        'message' => '只能对正常状态的承兑商操作',
                    ], 400);
                }

                if (!$enabled) {
                    $merchant->is_general_agent = false;
                    $merchant->save();
                    return response()->json([
                        'code' => 0,
                        'message' => '已取消总代理',
                    ]);
                }

                if ($merchant->is_general_agent) {
                    return response()->json([
                        'code' => 1,
                        'message' => '该承兑商已经是总代理',
                    ], 400);
                }

                $targetUserId = $merchant->user_id;
                $targetUser = User::where('user_id', $targetUserId)->first();
                if (!$targetUser) {
                    return response()->json(['code' => 1, 'message' => '用户不存在'], 400);
                }

                $existingGAMerchants = OtcMerchant::where('is_general_agent', true)->get();
                $gaUserIds = $existingGAMerchants->pluck('user_id')->toArray();

                if (!empty($gaUserIds)) {
                    // 1. 目标的上级链中不能有总代理
                    $checkUserId = $targetUser->referrer;
                    $visited = [];
                    while ($checkUserId && $checkUserId > 0 && !in_array($checkUserId, $visited)) {
                        if (in_array($checkUserId, $gaUserIds)) {
                            $gaUser = User::where('user_id', $checkUserId)->first();
                            return response()->json([
                                'code' => 1,
                                'message' => "不能指定：该承兑商的上级链中已有总代理（{$gaUser->username}），总代理之间不能存在上下级关系",
                            ], 400);
                        }
                        $visited[] = $checkUserId;
                        $parent = User::where('user_id', $checkUserId)->first();
                        $checkUserId = $parent ? $parent->referrer : 0;
                    }

                    // 2. 已有总代理的上级链中不能包含目标
                    foreach ($gaUserIds as $gaUid) {
                        $checkId = $gaUid;
                        $vis = [];
                        $gaUser = User::where('user_id', $gaUid)->first();
                        while ($gaUser && $gaUser->referrer > 0 && !in_array($gaUser->referrer, $vis)) {
                            if ($gaUser->referrer == $targetUserId) {
                                $gaName = User::where('user_id', $gaUid)->value('username');
                                return response()->json([
                                    'code' => 1,
                                    'message' => "不能指定：现有总代理（{$gaName}）是该承兑商的下级，总代理之间不能存在上下级关系",
                                ], 400);
                            }
                            $vis[] = $gaUser->referrer;
                            $gaUser = User::where('user_id', $gaUser->referrer)->first();
                        }
                    }
                }

                $merchant->is_general_agent = true;
                $merchant->save();

                return response()->json([
                    'code' => 0,
                    'message' => '已指定为总代理',
                ]);
            });
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
