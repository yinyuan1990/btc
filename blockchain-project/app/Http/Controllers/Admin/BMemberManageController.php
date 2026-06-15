<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BMemberAccount;
use App\Models\BMemberDeposit;
use App\Models\BMemberWithdrawal;
use App\Models\BMemberBalanceLog;
use App\Services\BMemberAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * B端会员管理控制器
 * 用于管理后台的会员账户管理、充值审核、提现审核
 */
class BMemberManageController extends Controller
{
    protected $memberAccountService;

    public function __construct(BMemberAccountService $memberAccountService)
    {
        $this->memberAccountService = $memberAccountService;
    }

    /**
     * 会员账户列表
     */
    public function accountList(Request $request)
    {
        $query = BMemberAccount::with('bMerchant');

        // 筛选条件
        if ($request->has('b_merchant_id')) {
            $query->where('b_merchant_id', $request->b_merchant_id);
        }

        if ($request->has('member_user_id')) {
            $query->where('member_user_id', 'like', '%' . $request->member_user_id . '%');
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // 排序
        $query->orderBy('created_at', 'desc');

        // 分页
        $accounts = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $accounts,
        ]);
    }

    /**
     * 会员账户详情
     */
    public function accountDetail($id)
    {
        $account = BMemberAccount::with(['bMerchant', 'orders', 'deposits', 'withdrawals'])
            ->findOrFail($id);

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $account,
        ]);
    }

    /**
     * 会员余额变动日志
     */
    public function balanceLogs($accountId, Request $request)
    {
        $query = BMemberBalanceLog::where('account_id', $accountId);

        // 筛选条件
        if ($request->has('coin_type')) {
            $query->where('coin_type', $request->coin_type);
        }

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // 排序
        $query->orderBy('created_at', 'desc');

        // 分页
        $logs = $query->paginate($request->get('per_page', 50));

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $logs,
        ]);
    }

    /**
     * CNY充值记录列表
     */
    public function depositList(Request $request)
    {
        $query = BMemberDeposit::with(['account', 'bMerchant']);

        // 筛选条件
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('coin_type')) {
            $query->where('coin_type', $request->coin_type);
        }

        if ($request->has('b_merchant_id')) {
            $query->where('b_merchant_id', $request->b_merchant_id);
        }

        // 排序
        $query->orderBy('created_at', 'desc');

        // 分页
        $deposits = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $deposits,
        ]);
    }

    /**
     * CNY充值审核
     */
    public function reviewDeposit(Request $request, $id)
    {
        $request->validate([
            'approved' => 'required|boolean',
            'reject_reason' => 'nullable|string|max:255',
        ]);

        try {
            return DB::transaction(function () use ($request, $id) {
                $deposit = BMemberDeposit::lockForUpdate()->findOrFail($id);

                if ($deposit->status !== BMemberDeposit::STATUS_PENDING) {
                    return response()->json([
                        'code' => 1,
                        'message' => '充值记录状态不正确',
                    ], 400);
                }

                $adminId = auth()->id(); // 假设使用auth中间件

                if ($request->approved) {
                    // 审核通过
                    $deposit->status = BMemberDeposit::STATUS_CONFIRMED;
                    $deposit->confirmed_at = now();
                    $deposit->confirmed_by = $adminId;
                    $deposit->save();

                    // 增加会员余额
                    if ($deposit->coin_type === BMemberDeposit::COIN_TYPE_CNY) {
                        $this->memberAccountService->depositCny(
                            $deposit->account_id,
                            $deposit->amount,
                            $deposit->id
                        );
                    }

                    Log::info('CNY充值审核通过', [
                        'deposit_id' => $deposit->id,
                        'account_id' => $deposit->account_id,
                        'amount' => $deposit->amount,
                        'admin_id' => $adminId,
                    ]);

                    return response()->json([
                        'code' => 0,
                        'message' => '审核通过',
                        'data' => $deposit,
                    ]);
                } else {
                    // 审核拒绝
                    $deposit->status = BMemberDeposit::STATUS_REJECTED;
                    $deposit->reject_reason = $request->reject_reason;
                    $deposit->confirmed_by = $adminId;
                    $deposit->save();

                    Log::info('CNY充值审核拒绝', [
                        'deposit_id' => $deposit->id,
                        'account_id' => $deposit->account_id,
                        'reason' => $request->reject_reason,
                        'admin_id' => $adminId,
                    ]);

                    return response()->json([
                        'code' => 0,
                        'message' => '审核拒绝',
                        'data' => $deposit,
                    ]);
                }
            });
        } catch (\Exception $e) {
            Log::error('CNY充值审核失败', [
                'deposit_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => '审核失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * CNY提现记录列表
     */
    public function withdrawalList(Request $request)
    {
        $query = BMemberWithdrawal::with(['account', 'bMerchant']);

        // 筛选条件
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('coin_type')) {
            $query->where('coin_type', $request->coin_type);
        }

        if ($request->has('b_merchant_id')) {
            $query->where('b_merchant_id', $request->b_merchant_id);
        }

        // 排序
        $query->orderBy('created_at', 'desc');

        // 分页
        $withdrawals = $query->paginate($request->get('per_page', 20));

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $withdrawals,
        ]);
    }

    /**
     * CNY提现审核
     */
    public function reviewWithdrawal(Request $request, $id)
    {
        $request->validate([
            'approved' => 'required|boolean',
            'reject_reason' => 'nullable|string|max:255',
        ]);

        try {
            return DB::transaction(function () use ($request, $id) {
                $withdrawal = BMemberWithdrawal::lockForUpdate()->findOrFail($id);

                if ($withdrawal->status !== BMemberWithdrawal::STATUS_PENDING) {
                    return response()->json([
                        'code' => 1,
                        'message' => '提现记录状态不正确',
                    ], 400);
                }

                $adminId = auth()->id();

                if ($request->approved) {
                    // 审核通过，更新为处理中
                    $withdrawal->status = BMemberWithdrawal::STATUS_PROCESSING;
                    $withdrawal->approved_at = now();
                    $withdrawal->approved_by = $adminId;
                    $withdrawal->save();

                    Log::info('CNY提现审核通过', [
                        'withdrawal_id' => $withdrawal->id,
                        'account_id' => $withdrawal->account_id,
                        'amount' => $withdrawal->amount,
                        'admin_id' => $adminId,
                    ]);

                    return response()->json([
                        'code' => 0,
                        'message' => '审核通过，请财务转账',
                        'data' => $withdrawal,
                    ]);
                } else {
                    // 审核拒绝，解冻余额
                    $account = BMemberAccount::lockForUpdate()->findOrFail($withdrawal->account_id);
                    $account->unfreezeCny($withdrawal->amount);

                    $withdrawal->status = BMemberWithdrawal::STATUS_REJECTED;
                    $withdrawal->reject_reason = $request->reject_reason;
                    $withdrawal->approved_by = $adminId;
                    $withdrawal->save();

                    Log::info('CNY提现审核拒绝', [
                        'withdrawal_id' => $withdrawal->id,
                        'account_id' => $withdrawal->account_id,
                        'reason' => $request->reject_reason,
                        'admin_id' => $adminId,
                    ]);

                    return response()->json([
                        'code' => 0,
                        'message' => '审核拒绝',
                        'data' => $withdrawal,
                    ]);
                }
            });
        } catch (\Exception $e) {
            Log::error('CNY提现审核失败', [
                'withdrawal_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => '审核失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 完成CNY提现（财务转账后调用）
     */
    public function completeWithdrawal(Request $request, $id)
    {
        $request->validate([
            'transfer_voucher' => 'nullable|string|max:255',
        ]);

        try {
            $withdrawal = $this->memberAccountService->completeWithdrawCny($id);

            if ($request->has('transfer_voucher')) {
                $withdrawal->transfer_voucher = $request->transfer_voucher;
                $withdrawal->save();
            }

            Log::info('CNY提现完成', [
                'withdrawal_id' => $withdrawal->id,
                'account_id' => $withdrawal->account_id,
                'amount' => $withdrawal->amount,
            ]);

            return response()->json([
                'code' => 0,
                'message' => '提现完成',
                'data' => $withdrawal,
            ]);
        } catch (\Exception $e) {
            Log::error('CNY提现完成失败', [
                'withdrawal_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => '操作失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 冻结/解冻会员账户
     */
    public function toggleAccountStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:active,frozen,disabled',
            'reason' => 'nullable|string|max:255',
        ]);

        try {
            $account = BMemberAccount::findOrFail($id);
            $oldStatus = $account->status;
            $account->status = $request->status;
            $account->save();

            Log::info('会员账户状态变更', [
                'account_id' => $account->id,
                'old_status' => $oldStatus,
                'new_status' => $request->status,
                'reason' => $request->reason,
                'admin_id' => auth()->id(),
            ]);

            return response()->json([
                'code' => 0,
                'message' => '操作成功',
                'data' => $account,
            ]);
        } catch (\Exception $e) {
            Log::error('会员账户状态变更失败', [
                'account_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => '操作失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 手动调整会员余额（需要高级权限）
     */
    public function adjustBalance(Request $request, $id)
    {
        // 权限检查：只有管理员和财务可以调整余额
        $admin = auth('admin')->user();
        if (!$admin || !in_array($admin->role, ['admin', 'finance'])) {
            return response()->json([
                'code' => 403,
                'message' => '无权执行此操作，需要管理员或财务权限',
            ], 403);
        }
        
        $request->validate([
            'coin_type' => 'required|in:usdt,cny',
            'amount' => 'required|numeric',
            'reason' => 'required|string|max:255',
        ]);

        try {
            return DB::transaction(function () use ($request, $id) {
                $account = BMemberAccount::lockForUpdate()->findOrFail($id);
                $coinType = $request->coin_type;
                $amount = $request->amount;
                $reason = $request->reason;

                $balanceBefore = $coinType === 'usdt' ? $account->usdt_balance : $account->cny_balance;

                if ($coinType === 'usdt') {
                    if ($amount > 0) {
                        $account->addUsdt($amount);
                    } else {
                        if (!$account->hasEnoughUsdt(abs($amount))) {
                            throw new \Exception('USDT余额不足');
                        }
                        $account->usdt_balance = bcsub($account->usdt_balance, abs($amount), 6);
                        $account->save();
                    }
                } else {
                    if ($amount > 0) {
                        $account->addCny($amount);
                    } else {
                        if (!$account->hasEnoughCny(abs($amount))) {
                            throw new \Exception('CNY余额不足');
                        }
                        $account->cny_balance = bcsub($account->cny_balance, abs($amount), 2);
                        $account->save();
                    }
                }

                $balanceAfter = $coinType === 'usdt' ? $account->usdt_balance : $account->cny_balance;

                // 记录日志
                BMemberBalanceLog::create([
                    'account_id' => $account->id,
                    'coin_type' => $coinType,
                    'amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'type' => BMemberBalanceLog::TYPE_ADMIN_ADJUST,
                    'memo' => $reason,
                    'related_id' => auth()->id(),
                    'related_type' => 'admin',
                ]);

                Log::warning('管理员调整会员余额', [
                    'account_id' => $account->id,
                    'coin_type' => $coinType,
                    'amount' => $amount,
                    'reason' => $reason,
                    'admin_id' => auth()->id(),
                ]);

                return response()->json([
                    'code' => 0,
                    'message' => '余额调整成功',
                    'data' => $account,
                ]);
            });
        } catch (\Exception $e) {
            Log::error('管理员调整会员余额失败', [
                'account_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => '操作失败：' . $e->getMessage(),
            ], 500);
        }
    }
}
