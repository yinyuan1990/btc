<?php

namespace App\Services;

use App\Models\BMemberAccount;
use App\Models\BMemberBalanceLog;
use App\Models\BMemberDeposit;
use App\Models\BMemberWithdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * B端会员账户服务
 * 负责管理B端会员的USDT和CNY余额
 */
class BMemberAccountService
{
    /**
     * 获取或创建会员账户
     */
    public function getOrCreateAccount($bMerchantId, $memberUserId, $memberUserName = null)
    {
        $account = BMemberAccount::where('b_merchant_id', $bMerchantId)
            ->where('member_user_id', $memberUserId)
            ->first();

        if (!$account) {
            $account = BMemberAccount::create([
                'b_merchant_id' => $bMerchantId,
                'member_user_id' => $memberUserId,
                'member_user_name' => $memberUserName,
                'status' => BMemberAccount::STATUS_ACTIVE,
            ]);

            Log::info('创建B端会员账户', [
                'account_id' => $account->id,
                'b_merchant_id' => $bMerchantId,
                'member_user_id' => $memberUserId,
            ]);
        }

        return $account;
    }

    /**
     * 会员卖USDT（扣除会员USDT，冻结到订单）
     */
    public function sellUsdt($accountId, $amount, $orderId)
    {
        return DB::transaction(function () use ($accountId, $amount, $orderId) {
            $account = BMemberAccount::lockForUpdate()->findOrFail($accountId);

            if (!$account->isActive()) {
                throw new \Exception('账户已被冻结或禁用');
            }

            if (!$account->hasEnoughUsdt($amount)) {
                throw new \Exception('USDT余额不足');
            }

            $balanceBefore = $account->usdt_balance;

            // 冻结USDT
            $account->freezeUsdt($amount);

            // 记录日志
            $this->logBalanceChange(
                $account->id,
                'usdt',
                '-' . $amount,
                $balanceBefore,
                $account->usdt_balance,
                BMemberBalanceLog::TYPE_ORDER_FREEZE,
                '卖出USDT订单冻结',
                $orderId,
                'order'
            );

            Log::info('会员卖USDT', [
                'account_id' => $accountId,
                'amount' => $amount,
                'order_id' => $orderId,
            ]);

            return $account;
        });
    }

    /**
     * 会员买USDT（增加会员USDT余额）
     */
    public function buyUsdt($accountId, $amount, $orderId)
    {
        return DB::transaction(function () use ($accountId, $amount, $orderId) {
            $account = BMemberAccount::lockForUpdate()->findOrFail($accountId);

            if (!$account->isActive()) {
                throw new \Exception('账户已被冻结或禁用');
            }

            $balanceBefore = $account->usdt_balance;

            // 增加USDT余额
            $account->addUsdt($amount);

            // 更新统计
            $account->total_buy_amount = bcadd($account->total_buy_amount, (string)$amount, 6);
            $account->total_orders += 1;
            $account->last_trade_at = now();
            $account->save();

            // 记录日志
            $this->logBalanceChange(
                $account->id,
                'usdt',
                $amount,
                $balanceBefore,
                $account->usdt_balance,
                BMemberBalanceLog::TYPE_ORDER_INCOME,
                '买入USDT订单完成',
                $orderId,
                'order'
            );

            Log::info('会员买USDT', [
                'account_id' => $accountId,
                'amount' => $amount,
                'order_id' => $orderId,
            ]);

            return $account;
        });
    }

    /**
     * 订单完成 - 扣除冻结的USDT（卖单）
     */
    public function completeSellOrder($accountId, $amount, $cnyAmount, $orderId)
    {
        return DB::transaction(function () use ($accountId, $amount, $cnyAmount, $orderId) {
            $account = BMemberAccount::lockForUpdate()->findOrFail($accountId);

            // 扣除冻结的USDT
            $account->deductFrozenUsdt($amount);

            // 增加CNY余额
            $cnyBalanceBefore = $account->cny_balance;
            $account->addCny($cnyAmount);

            // 更新统计
            $account->total_sell_amount = bcadd($account->total_sell_amount, (string)$amount, 6);
            $account->total_orders += 1;
            $account->last_trade_at = now();
            $account->save();

            // 记录USDT扣除日志
            $this->logBalanceChange(
                $account->id,
                'usdt',
                '-' . $amount,
                $amount, // 冻结余额
                '0',
                BMemberBalanceLog::TYPE_ORDER_DEDUCT,
                '卖出USDT订单完成，扣除冻结余额',
                $orderId,
                'order'
            );

            // 记录CNY增加日志
            $this->logBalanceChange(
                $account->id,
                'cny',
                $cnyAmount,
                $cnyBalanceBefore,
                $account->cny_balance,
                BMemberBalanceLog::TYPE_ORDER_INCOME,
                '卖出USDT订单完成，获得CNY',
                $orderId,
                'order'
            );

            Log::info('会员卖单完成', [
                'account_id' => $accountId,
                'usdt_amount' => $amount,
                'cny_amount' => $cnyAmount,
                'order_id' => $orderId,
            ]);

            return $account;
        });
    }

    /**
     * 订单取消 - 解冻USDT（卖单）
     */
    public function cancelSellOrder($accountId, $amount, $orderId)
    {
        return DB::transaction(function () use ($accountId, $amount, $orderId) {
            $account = BMemberAccount::lockForUpdate()->findOrFail($accountId);

            $balanceBefore = $account->usdt_balance;

            // 解冻USDT
            $account->unfreezeUsdt($amount);

            // 记录日志
            $this->logBalanceChange(
                $account->id,
                'usdt',
                $amount,
                $balanceBefore,
                $account->usdt_balance,
                BMemberBalanceLog::TYPE_ORDER_UNFREEZE,
                '卖出USDT订单取消，解冻余额',
                $orderId,
                'order'
            );

            Log::info('会员卖单取消', [
                'account_id' => $accountId,
                'amount' => $amount,
                'order_id' => $orderId,
            ]);

            return $account;
        });
    }

    /**
     * CNY充值（会员转账到平台银行账户后，客服审核通过）
     */
    public function depositCny($accountId, $amount, $depositId)
    {
        return DB::transaction(function () use ($accountId, $amount, $depositId) {
            $account = BMemberAccount::lockForUpdate()->findOrFail($accountId);

            $balanceBefore = $account->cny_balance;

            // 增加CNY余额
            $account->addCny($amount);

            // 记录日志
            $this->logBalanceChange(
                $account->id,
                'cny',
                $amount,
                $balanceBefore,
                $account->cny_balance,
                BMemberBalanceLog::TYPE_DEPOSIT,
                'CNY充值',
                $depositId,
                'deposit'
            );

            Log::info('会员CNY充值', [
                'account_id' => $accountId,
                'amount' => $amount,
                'deposit_id' => $depositId,
            ]);

            return $account;
        });
    }

    /**
     * CNY提现申请
     */
    public function withdrawCny($accountId, $amount, $bankInfo)
    {
        return DB::transaction(function () use ($accountId, $amount, $bankInfo) {
            $account = BMemberAccount::lockForUpdate()->findOrFail($accountId);

            if (!$account->isActive()) {
                throw new \Exception('账户已被冻结或禁用');
            }

            if (!$account->hasEnoughCny($amount)) {
                throw new \Exception('CNY余额不足');
            }

            // 计算手续费（可配置）
            $feeRate = config('escrow.withdrawal_fee_rate', 0.001); // 0.1%
            $fee = bcmul($amount, (string)$feeRate, 2);
            $actualAmount = bcsub($amount, $fee, 2);

            // 冻结CNY
            $account->freezeCny($amount);

            // 创建提现记录
            $withdrawal = BMemberWithdrawal::create([
                'account_id' => $account->id,
                'b_merchant_id' => $account->b_merchant_id,
                'member_user_id' => $account->member_user_id,
                'coin_type' => BMemberWithdrawal::COIN_TYPE_CNY,
                'amount' => $amount,
                'fee' => $fee,
                'actual_amount' => $actualAmount,
                'bank_name' => $bankInfo['bank_name'],
                'bank_account' => $bankInfo['bank_account'],
                'account_name' => $bankInfo['account_name'],
                'status' => BMemberWithdrawal::STATUS_PENDING,
            ]);

            // 记录日志
            $this->logBalanceChange(
                $account->id,
                'cny',
                '-' . $amount,
                $account->cny_balance + $amount,
                $account->cny_balance,
                BMemberBalanceLog::TYPE_ORDER_FREEZE,
                'CNY提现申请，冻结余额',
                $withdrawal->id,
                'withdrawal'
            );

            Log::info('会员CNY提现申请', [
                'account_id' => $accountId,
                'amount' => $amount,
                'withdrawal_id' => $withdrawal->id,
            ]);

            return $withdrawal;
        });
    }

    /**
     * CNY提现完成
     */
    public function completeWithdrawCny($withdrawalId)
    {
        return DB::transaction(function () use ($withdrawalId) {
            $withdrawal = BMemberWithdrawal::lockForUpdate()->findOrFail($withdrawalId);

            if ($withdrawal->status !== BMemberWithdrawal::STATUS_PROCESSING) {
                throw new \Exception('提现状态不正确');
            }

            $account = BMemberAccount::lockForUpdate()->findOrFail($withdrawal->account_id);

            // 扣除冻结的CNY
            $account->deductFrozenCny($withdrawal->amount);

            // 更新提现状态
            $withdrawal->status = BMemberWithdrawal::STATUS_COMPLETED;
            $withdrawal->completed_at = now();
            $withdrawal->save();

            // 记录日志
            $this->logBalanceChange(
                $account->id,
                'cny',
                '-' . $withdrawal->amount,
                $withdrawal->amount,
                '0',
                BMemberBalanceLog::TYPE_WITHDRAWAL,
                'CNY提现完成',
                $withdrawal->id,
                'withdrawal'
            );

            Log::info('会员CNY提现完成', [
                'account_id' => $account->id,
                'amount' => $withdrawal->amount,
                'withdrawal_id' => $withdrawal->id,
            ]);

            return $withdrawal;
        });
    }

    /**
     * 记录余额变动日志
     */
    protected function logBalanceChange($accountId, $coinType, $amount, $balanceBefore, $balanceAfter, $type, $memo, $relatedId = null, $relatedType = null)
    {
        BMemberBalanceLog::create([
            'account_id' => $accountId,
            'coin_type' => $coinType,
            'amount' => $amount,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
            'type' => $type,
            'memo' => $memo,
            'related_id' => $relatedId,
            'related_type' => $relatedType,
        ]);
    }
}
