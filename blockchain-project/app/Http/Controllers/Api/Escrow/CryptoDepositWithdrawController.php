<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class CryptoDepositWithdrawController extends ApiController
{
    /**
     * 获取充币地址
     */
    public function getDepositAddress()
    {
        $user = auth('api')->user();

        $depositAddress = config('blockchain.tron.platform_address') ?: env('TRON_PLATFORM_ADDRESS', '');

        return $this->successWithData([
            'address' => $depositAddress,
            'network' => 'TRON (TRC-20)',
            'token' => 'USDT',
        ]);
    }

    /**
     * 获取充币记录
     */
    public function getDepositRecords(Request $request)
    {
        $user = auth('api')->user();

        $query = DB::table('usdt_deposits')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc');

        // 分页
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);
        $offset = ($page - 1) * $pageSize;

        $total = $query->count();
        $records = $query->offset($offset)->limit($pageSize)->get()->map(function ($record) {
            return [
                'id' => $record->id,
                'fromAddress' => $record->from_address,
                'toAddress' => $record->to_address,
                'txid' => $record->txid,
                'amount' => $record->amount,
                'status' => $record->status,
                'confirmations' => $record->confirmations,
                'detectedAt' => $record->detected_at,
                'confirmedAt' => $record->confirmed_at,
                'createdAt' => $record->created_at,
            ];
        });

        return $this->successWithData([
            'list' => $records,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 提交提币申请
     */
    public function applyWithdraw(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'to_address' => 'required|string|regex:/^T[a-zA-Z1-9]{33}$/',
            'amount' => 'required|numeric|min:1',
            'trade_password' => 'required|string',
            'sms_code' => 'nullable|string|size:6',
            'email_code' => 'nullable|string|size:6',
        ])) return $vr;

        $user = auth('api')->user();

        if (!$request->sms_code && !$request->email_code) {
            return $this->error('请输入验证码');
        }

        if (!$user->payword || !Hash::check($request->trade_password, $user->payword)) {
            return $this->error('交易密码错误');
        }

        if ($request->email_code) {
            $emailCheck = checkEmailCode($user->email, $request->email_code, 'withdraw');
            if ($emailCheck !== true) {
                return $this->error($emailCheck);
            }
        } elseif ($request->sms_code) {
            $smsCheck = checkSMSCode($user->phone, $request->sms_code, 'withdraw', $user->country_code);
            if ($smsCheck !== true) {
                return $this->error(is_string($smsCheck) ? $smsCheck : '验证码错误或已过期');
            }
        }

        // 承兑商从 deposit_amount 扣，普通用户从 usdt_balance 扣
        $merchant = DB::table('otc_merchants')->where('user_id', $user->id)->where('status', 1)->first();
        $availableBalance = 0;

        if ($merchant) {
            // 只有买单锁定保证金
            $lockedInOrders = DB::table('escrow_orders')
                ->where('merchant_id', $merchant->id)
                ->where('order_type', 1) // TYPE_BUY
                ->whereIn('status', [0, 1, 2])
                ->sum('usdt_amount');
            $availableBalance = bcsub($merchant->deposit_amount, $lockedInOrders, 6);
        } else {
            $availableBalance = $user->usdt_balance ?? 0;
        }

        if (bccomp($availableBalance, $request->amount, 6) < 0) {
            return $this->error("余额不足，可用: {$availableBalance} USDT");
        }

        $gasFee = 1; // 1 USDT 手续费
        $actualAmount = bcsub($request->amount, $gasFee, 6);

        if (bccomp($actualAmount, '0', 6) <= 0) {
            return $this->error('提币金额过小，不足以支付手续费');
        }

        DB::beginTransaction();
        try {
            if ($merchant) {
                DB::table('otc_merchants')->where('id', $merchant->id)
                    ->decrement('deposit_amount', $request->amount);
                $sellListing = \App\Models\Escrow\MerchantListing::where('merchant_id', $merchant->id)
                    ->where('type', \App\Models\Escrow\MerchantListing::TYPE_SELL)
                    ->where('status', 1)->first();
                if ($sellListing) {
                    $newVal = bcsub((string) $sellListing->available_amount, (string) $request->amount, 6);
                    $sellListing->available_amount = bccomp($newVal, '0', 6) < 0 ? '0.000000' : $newVal;
                    $sellListing->save();
                }
            } else {
                DB::table('users')->where('id', $user->id)->decrement('usdt_balance', $request->amount);
            }

            $withdrawalId = DB::table('usdt_withdrawals')->insertGetId([
                'user_id' => $user->id,
                'to_address' => $request->to_address,
                'amount' => $request->amount,
                'gas_fee' => $gasFee,
                'actual_amount' => $actualAmount,
                'status' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::commit();

            // 清除验证码
            cache()->forget("sms_withdraw_{$user->phone}");

            return $this->successWithData(['id' => $withdrawalId], '提币申请已提交，请等待审核');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('提币申请失败：' . $e->getMessage());
        }
    }

    /**
     * 获取 USDT 提现可用余额
     */
    public function getWithdrawBalance()
    {
        $user = auth('api')->user();
        $merchant = DB::table('otc_merchants')->where('user_id', $user->id)->where('status', 1)->first();

        if ($merchant) {
            // 只有买单锁定保证金
            $lockedInOrders = DB::table('escrow_orders')
                ->where('merchant_id', $merchant->id)
                ->where('order_type', 1) // TYPE_BUY
                ->whereIn('status', [0, 1, 2])
                ->sum('usdt_amount');
            $available = bcsub($merchant->deposit_amount, $lockedInOrders, 6);
            return $this->successWithData([
                'total_deposit' => $merchant->deposit_amount,
                'locked_in_orders' => $lockedInOrders,
                'available_balance' => $available,
                'fee' => '1',
                'min_amount' => '2',
            ]);
        }

        return $this->successWithData([
            'total_deposit' => '0',
            'locked_in_orders' => '0',
            'available_balance' => '0',
            'fee' => '1',
            'min_amount' => '2',
        ]);
    }

    /**
     * 获取提币记录
     */
    public function getWithdrawRecords(Request $request)
    {
        $user = auth('api')->user();

        $query = DB::table('usdt_withdrawals')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc');

        // 分页
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);
        $offset = ($page - 1) * $pageSize;

        $total = $query->count();
        $records = $query->offset($offset)->limit($pageSize)->get()->map(function ($record) {
            return [
                'id' => $record->id,
                'toAddress' => $record->to_address,
                'amount' => $record->amount,
                'gasFee' => $record->gas_fee,
                'actualAmount' => $record->actual_amount,
                'status' => $record->status,
                'txid' => $record->txid,
                'rejectReason' => $record->reject_reason,
                'reviewedAt' => $record->reviewed_at,
                'completedAt' => $record->completed_at,
                'createdAt' => $record->created_at,
            ];
        });

        return $this->successWithData([
            'list' => $records,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 获取Gas费估算
     */
    public function getGasFee()
    {
        // 这里简化为固定值，实际应该调用区块链API查询当前Gas费
        $gasFee = 0.5; // 0.5 USDT

        return $this->successWithData([
            'gas_fee' => $gasFee,
            'network' => 'BSC',
            'estimated_time' => '3-5分钟',
        ]);
    }

    /**
     * 发送提币验证码（短信或邮箱）
     */
    public function sendWithdrawSmsCode(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'amount' => 'required|numeric|min:10',
            'verify_type' => 'nullable|in:sms,email',
        ])) return $vr;

        $user = auth('api')->user();

        if (blank($user->email)) {
            return $this->error('请先绑定邮箱');
        }

        $result = sendEmailCode($user->email, 'withdraw');
        if ($result === true) {
            return $this->success('邮箱验证码已发送');
        }
        return $this->error(0, $result ?: '邮箱发送失败');
    }
}
