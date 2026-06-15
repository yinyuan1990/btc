<?php

namespace App\Services;

use App\Models\UsdtWithdrawal;
use App\Models\CnyWithdrawal;
use App\Models\WithdrawalConfig;
use App\Models\User;
use App\Models\OtcMerchant;
use App\Models\UserWallet;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class WithdrawalService
{
    protected $blockchainService;

    public function __construct()
    {
        // 使用工厂类创建区块链服务
        $this->blockchainService = BlockchainServiceFactory::create();
    }

    /**
     * 创建 USDT 提币申请
     */
    public function createUsdtWithdrawal($userId, $address, $amount)
    {
        return DB::transaction(function () use ($userId, $address, $amount) {
            // 获取配置
            $config = WithdrawalConfig::where('type', WithdrawalConfig::TYPE_USDT)->first();
            if (!$config || !$config->enabled) {
                throw new \Exception('提币功能暂未开放');
            }

            // 验证最小金额
            if ($amount < $config->min_amount) {
                throw new \Exception('提币金额不能小于 ' . $config->min_amount . ' USDT');
            }

            // 验证单日限额
            $todayTotal = UsdtWithdrawal::where('user_id', $userId)
                ->whereDate('created_at', Carbon::today())
                ->whereIn('status', [UsdtWithdrawal::STATUS_PENDING, UsdtWithdrawal::STATUS_PROCESSING, UsdtWithdrawal::STATUS_COMPLETED])
                ->sum('amount');

            if ($todayTotal + $amount > $config->daily_limit) {
                $remaining = $config->daily_limit - $todayTotal;
                throw new \Exception('超出单日提币限额，今日剩余额度：' . $remaining . ' USDT');
            }

            // 获取用户钱包
            $wallet = UserWallet::where('user_id', $userId)->lockForUpdate()->first();
            if (!$wallet) {
                throw new \Exception('钱包不存在');
            }

            // 计算 Gas 费（USDT 等值）
            $gasFee = $config->getEstimatedGasFee();
            $totalAmount = $amount + $gasFee;

            // 验证余额
            if ($wallet->usdt < $totalAmount) {
                throw new \Exception('USDT 余额不足');
            }

            // 冻结余额
            $wallet->usdt -= $totalAmount;
            $wallet->usdt_frozen += $totalAmount;
            $wallet->save();

            // 创建提币订单
            $withdrawal = UsdtWithdrawal::create([
                'user_id' => $userId,
                'address' => $address,
                'amount' => $amount,
                'gas_fee' => $gasFee,
                'total_amount' => $totalAmount,
                'status' => UsdtWithdrawal::STATUS_PENDING,
            ]);

            // 记录钱包日志
            $this->logWalletChange($userId, 'usdt', -$totalAmount, 'withdrawal_freeze', '提币冻结', $withdrawal->id);

            return $withdrawal;
        });
    }

    /**
     * 创建 CNY 提现申请
     */
    public function createCnyWithdrawal($merchantId, $amount, $paymentMethod, $paymentAccount)
    {
        return DB::transaction(function () use ($merchantId, $amount, $paymentMethod, $paymentAccount) {
            // 获取配置
            $config = WithdrawalConfig::where('type', WithdrawalConfig::TYPE_CNY)->first();
            if (!$config || !$config->enabled) {
                throw new \Exception('提现功能暂未开放');
            }

            // 验证最小金额
            if ($amount < $config->min_amount) {
                throw new \Exception('提现金额不能小于 ' . $config->min_amount . ' CNY');
            }

            // 验证单日限额
            $todayTotal = CnyWithdrawal::where('merchant_id', $merchantId)
                ->whereDate('created_at', Carbon::today())
                ->whereIn('status', [CnyWithdrawal::STATUS_PENDING, CnyWithdrawal::STATUS_PROCESSING, CnyWithdrawal::STATUS_COMPLETED])
                ->sum('amount');

            if ($todayTotal + $amount > $config->daily_limit) {
                $remaining = $config->daily_limit - $todayTotal;
                throw new \Exception('超出单日提现限额，今日剩余额度：' . $remaining . ' CNY');
            }

            // 获取承兑商账户
            $merchant = OtcMerchant::where('id', $merchantId)->lockForUpdate()->first();
            if (!$merchant) {
                throw new \Exception('承兑商不存在');
            }

            // 计算手续费
            $fee = $config->calculateFee($amount);
            $actualAmount = $amount - $fee;

            // 验证余额
            if ($merchant->balance < $amount) {
                throw new \Exception('CNY 余额不足');
            }

            // 冻结余额
            $merchant->balance -= $amount;
            $merchant->cny_frozen += $amount;
            $merchant->save();

            // 脱敏账号
            $accountNumberMasked = $this->maskAccountNumber($paymentAccount['account_number'], $paymentMethod);

            // 创建提现订单
            $withdrawal = CnyWithdrawal::create([
                'merchant_id' => $merchantId,
                'amount' => $amount,
                'fee' => $fee,
                'actual_amount' => $actualAmount,
                'payment_method' => $paymentMethod,
                'payment_account' => json_encode($paymentAccount),
                'account_name' => $paymentAccount['account_name'],
                'account_number_masked' => $accountNumberMasked,
                'status' => CnyWithdrawal::STATUS_PENDING,
            ]);

            return $withdrawal;
        });
    }

    /**
     * 审核通过 USDT 提币
     */
    public function approveUsdtWithdrawal($withdrawalId, $adminId)
    {
        return DB::transaction(function () use ($withdrawalId, $adminId) {
            $withdrawal = UsdtWithdrawal::where('id', $withdrawalId)
                ->lockForUpdate()
                ->first();

            if (!$withdrawal) {
                throw new \Exception('提币订单不存在');
            }

            if ($withdrawal->status !== UsdtWithdrawal::STATUS_PENDING) {
                throw new \Exception('订单状态不正确');
            }

            // 更新为处理中
            $withdrawal->status = UsdtWithdrawal::STATUS_PROCESSING;
            $withdrawal->approved_by = $adminId;
            $withdrawal->approved_at = now();
            $withdrawal->save();

            // 调用链上转账
            try {
                $txHash = $this->transferOnChain($withdrawal->address, $withdrawal->amount);
                
                // 转账成功
                $this->completeUsdtWithdrawal($withdrawalId, $txHash);
                
                return ['success' => true, 'tx_hash' => $txHash];
            } catch (\Exception $e) {
                // 转账失败
                $this->failUsdtWithdrawal($withdrawalId, $e->getMessage());
                
                throw new \Exception('链上转账失败：' . $e->getMessage());
            }
        });
    }

    /**
     * 完成 USDT 提币
     */
    protected function completeUsdtWithdrawal($withdrawalId, $txHash)
    {
        return DB::transaction(function () use ($withdrawalId, $txHash) {
            $withdrawal = UsdtWithdrawal::lockForUpdate()->find($withdrawalId);
            
            // 更新订单状态
            $withdrawal->status = UsdtWithdrawal::STATUS_COMPLETED;
            $withdrawal->tx_hash = $txHash;
            $withdrawal->completed_at = now();
            $withdrawal->save();

            // 扣减冻结余额
            $wallet = UserWallet::where('user_id', $withdrawal->user_id)->lockForUpdate()->first();
            $wallet->usdt_frozen -= $withdrawal->total_amount;
            $wallet->save();

            // 记录钱包日志
            $this->logWalletChange(
                $withdrawal->user_id,
                'usdt',
                -$withdrawal->total_amount,
                'withdrawal_completed',
                '提币完成',
                $withdrawal->id
            );
        });
    }

    /**
     * USDT 提币失败
     */
    protected function failUsdtWithdrawal($withdrawalId, $reason)
    {
        return DB::transaction(function () use ($withdrawalId, $reason) {
            $withdrawal = UsdtWithdrawal::lockForUpdate()->find($withdrawalId);
            
            // 更新订单状态
            $withdrawal->status = UsdtWithdrawal::STATUS_FAILED;
            $withdrawal->fail_reason = $reason;
            $withdrawal->save();

            // 解冻余额
            $wallet = UserWallet::where('user_id', $withdrawal->user_id)->lockForUpdate()->first();
            $wallet->usdt += $withdrawal->total_amount;
            $wallet->usdt_frozen -= $withdrawal->total_amount;
            $wallet->save();

            // 记录钱包日志
            $this->logWalletChange(
                $withdrawal->user_id,
                'usdt',
                $withdrawal->total_amount,
                'withdrawal_failed',
                '提币失败退回',
                $withdrawal->id
            );
        });
    }

    /**
     * 拒绝 USDT 提币
     */
    public function rejectUsdtWithdrawal($withdrawalId, $reason, $adminId)
    {
        return DB::transaction(function () use ($withdrawalId, $reason, $adminId) {
            $withdrawal = UsdtWithdrawal::lockForUpdate()->find($withdrawalId);

            if (!$withdrawal || $withdrawal->status !== UsdtWithdrawal::STATUS_PENDING) {
                throw new \Exception('订单状态不正确');
            }

            // 更新订单状态
            $withdrawal->status = UsdtWithdrawal::STATUS_REJECTED;
            $withdrawal->reject_reason = $reason;
            $withdrawal->approved_by = $adminId;
            $withdrawal->approved_at = now();
            $withdrawal->save();

            // 解冻余额
            $wallet = UserWallet::where('user_id', $withdrawal->user_id)->lockForUpdate()->first();
            $wallet->usdt += $withdrawal->total_amount;
            $wallet->usdt_frozen -= $withdrawal->total_amount;
            $wallet->save();

            // 记录钱包日志
            $this->logWalletChange(
                $withdrawal->user_id,
                'usdt',
                $withdrawal->total_amount,
                'withdrawal_rejected',
                '提币被拒绝退回',
                $withdrawal->id
            );
        });
    }

    /**
     * 审核通过 CNY 提现
     */
    public function approveCnyWithdrawal($withdrawalId, $adminId)
    {
        return DB::transaction(function () use ($withdrawalId, $adminId) {
            $withdrawal = CnyWithdrawal::lockForUpdate()->find($withdrawalId);

            if (!$withdrawal || $withdrawal->status !== CnyWithdrawal::STATUS_PENDING) {
                throw new \Exception('订单状态不正确');
            }

            // 更新为处理中
            $withdrawal->status = CnyWithdrawal::STATUS_PROCESSING;
            $withdrawal->approved_by = $adminId;
            $withdrawal->approved_at = now();
            $withdrawal->save();

            return $withdrawal;
        });
    }

    /**
     * 完成 CNY 提现
     */
    public function completeCnyWithdrawal($withdrawalId, $paymentVoucher = null)
    {
        return DB::transaction(function () use ($withdrawalId, $paymentVoucher) {
            $withdrawal = CnyWithdrawal::lockForUpdate()->find($withdrawalId);

            if (!$withdrawal || $withdrawal->status !== CnyWithdrawal::STATUS_PROCESSING) {
                throw new \Exception('订单状态不正确');
            }

            // 更新订单状态
            $withdrawal->status = CnyWithdrawal::STATUS_COMPLETED;
            $withdrawal->payment_voucher = $paymentVoucher;
            $withdrawal->completed_at = now();
            $withdrawal->save();

            // 扣减冻结余额
            $merchant = OtcMerchant::where('id', $withdrawal->merchant_id)->lockForUpdate()->first();
            $merchant->cny_frozen -= $withdrawal->amount;
            $merchant->save();
        });
    }

    /**
     * 拒绝 CNY 提现
     */
    public function rejectCnyWithdrawal($withdrawalId, $reason, $adminId)
    {
        return DB::transaction(function () use ($withdrawalId, $reason, $adminId) {
            $withdrawal = CnyWithdrawal::lockForUpdate()->find($withdrawalId);

            if (!$withdrawal || $withdrawal->status !== CnyWithdrawal::STATUS_PENDING) {
                throw new \Exception('订单状态不正确');
            }

            // 更新订单状态
            $withdrawal->status = CnyWithdrawal::STATUS_REJECTED;
            $withdrawal->reject_reason = $reason;
            $withdrawal->approved_by = $adminId;
            $withdrawal->approved_at = now();
            $withdrawal->save();

            // 解冻余额
            $merchant = OtcMerchant::where('id', $withdrawal->merchant_id)->lockForUpdate()->first();
            $merchant->balance += $withdrawal->amount;
            $merchant->cny_frozen -= $withdrawal->amount;
            $merchant->save();
        });
    }

    /**
     * 链上转账（调用区块链服务）
     */
    protected function transferOnChain($address, $amount)
    {
        if (config('app.env') === 'local') {
            // 测试环境返回模拟哈希
            return bin2hex(random_bytes(32));
        }

        return $this->blockchainService->transferUsdt($address, $amount);
    }

    /**
     * 脱敏账号
     */
    protected function maskAccountNumber($accountNumber, $paymentMethod)
    {
        $length = strlen($accountNumber);
        
        if ($paymentMethod === 'bank') {
            // 银行卡：显示前 4 位和后 4 位
            if ($length <= 8) {
                return str_repeat('*', $length);
            }
            return substr($accountNumber, 0, 4) . str_repeat('*', $length - 8) . substr($accountNumber, -4);
        } else {
            // 支付宝/微信：显示前 3 位和后 4 位
            if ($length <= 7) {
                return str_repeat('*', $length);
            }
            return substr($accountNumber, 0, 3) . str_repeat('*', $length - 7) . substr($accountNumber, -4);
        }
    }

    /**
     * 记录钱包变动日志
     */
    protected function logWalletChange($userId, $coinType, $amount, $type, $memo, $relatedId = null)
    {
        \App\Models\UserWalletLog::create([
            'user_id' => $userId,
            'coin_type' => $coinType,
            'amount' => $amount,
            'type' => $type,
            'memo' => $memo,
            'related_id' => $relatedId,
        ]);
    }
}
