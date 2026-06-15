<?php

namespace App\Services\Escrow;

use App\Models\Escrow\MemberAsset;
use App\Models\Escrow\WithdrawOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 提现服务
 */
class WithdrawService
{
    protected MemberAssetService $assetService;
    protected ContractService $contractService;

    public function __construct(
        MemberAssetService $assetService,
        ContractService $contractService
    ) {
        $this->assetService = $assetService;
        $this->contractService = $contractService;
    }

    /**
     * 创建USDT提现订单
     */
    public function createUsdtWithdraw(int $userId, string $amount, string $address): WithdrawOrder
    {
        return DB::transaction(function () use ($userId, $amount, $address) {
            // 验证地址格式
            if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $address)) {
                throw new \Exception('无效的钱包地址');
            }

            // 验证金额
            $minAmount = config('escrow.withdraw.min_usdt', 10);
            if (bccomp($amount, (string) $minAmount, 6) < 0) {
                throw new \Exception("提现金额不能低于 {$minAmount} USDT");
            }

            // 检查余额
            $asset = MemberAsset::where('user_id', $userId)->first();
            if (!$asset || bccomp($asset->getAvailableUsdt(), $amount, 6) < 0) {
                throw new \Exception('USDT余额不足');
            }

            // 计算手续费
            $feeRate = config('escrow.withdraw.usdt_fee_rate', 0.001); // 0.1%
            $fee = bcmul($amount, (string) $feeRate, 6);
            $actualAmount = bcsub($amount, $fee, 6);

            // 冻结余额
            if (!$this->assetService->freezeUsdt($userId, $amount)) {
                throw new \Exception('冻结余额失败');
            }

            // 创建提现订单
            $withdraw = WithdrawOrder::create([
                'order_no' => $this->generateOrderNo(),
                'user_id' => $userId,
                'asset_type' => 'USDT',
                'amount' => $amount,
                'fee' => $fee,
                'actual_amount' => $actualAmount,
                'to_address' => $address,
                'status' => WithdrawOrder::STATUS_PENDING,
            ]);

            Log::info('USDT提现订单创建成功', [
                'withdraw_id' => $withdraw->id,
                'user_id' => $userId,
                'amount' => $amount,
                'address' => $address,
            ]);

            return $withdraw;
        });
    }

    /**
     * 创建CNY提现订单
     */
    public function createCnyWithdraw(int $userId, string $amount, array $bankInfo): WithdrawOrder
    {
        return DB::transaction(function () use ($userId, $amount, $bankInfo) {
            // 验证金额
            $minAmount = config('escrow.withdraw.min_cny', 100);
            if (bccomp($amount, (string) $minAmount, 2) < 0) {
                throw new \Exception("提现金额不能低于 {$minAmount} CNY");
            }

            // 检查余额
            $asset = MemberAsset::where('user_id', $userId)->first();
            if (!$asset || bccomp($asset->getAvailableCny(), $amount, 2) < 0) {
                throw new \Exception('CNY余额不足');
            }

            // 计算手续费
            $feeRate = config('escrow.withdraw.cny_fee_rate', 0.002); // 0.2%
            $fee = bcmul($amount, (string) $feeRate, 2);
            $actualAmount = bcsub($amount, $fee, 2);

            // 冻结余额
            $asset->cny_frozen = bcadd($asset->cny_frozen, $amount, 2);
            $asset->save();

            // 创建提现订单
            $withdraw = WithdrawOrder::create([
                'order_no' => $this->generateOrderNo(),
                'user_id' => $userId,
                'asset_type' => 'CNY',
                'amount' => $amount,
                'fee' => $fee,
                'actual_amount' => $actualAmount,
                'bank_info' => json_encode($bankInfo),
                'status' => WithdrawOrder::STATUS_PENDING,
            ]);

            Log::info('CNY提现订单创建成功', [
                'withdraw_id' => $withdraw->id,
                'user_id' => $userId,
                'amount' => $amount,
            ]);

            return $withdraw;
        });
    }

    /**
     * 审核提现订单
     */
    public function reviewWithdraw(int $withdrawId, bool $approved, string $reason = ''): bool
    {
        return DB::transaction(function () use ($withdrawId, $approved, $reason) {
            $withdraw = WithdrawOrder::lockForUpdate()->findOrFail($withdrawId);

            if ($withdraw->status !== WithdrawOrder::STATUS_PENDING) {
                throw new \Exception('订单状态不允许审核');
            }

            if ($approved) {
                // 审核通过
                $withdraw->status = WithdrawOrder::STATUS_PROCESSING;
                $withdraw->reviewed_at = now();
                $withdraw->save();

                // 执行提现
                if ($withdraw->asset_type === 'USDT') {
                    $this->executeUsdtWithdraw($withdraw);
                } else {
                    $this->executeCnyWithdraw($withdraw);
                }
            } else {
                // 审核拒绝，退还余额
                $withdraw->status = WithdrawOrder::STATUS_REJECTED;
                $withdraw->reject_reason = $reason;
                $withdraw->reviewed_at = now();
                $withdraw->save();

                if ($withdraw->asset_type === 'USDT') {
                    $this->assetService->unfreezeUsdt($withdraw->user_id, $withdraw->amount);
                } else {
                    $asset = MemberAsset::where('user_id', $withdraw->user_id)->first();
                    $asset->cny_frozen = bcsub($asset->cny_frozen, $withdraw->amount, 2);
                    $asset->save();
                }
            }

            return true;
        });
    }

    /**
     * 执行USDT提现
     */
    protected function executeUsdtWithdraw(WithdrawOrder $withdraw): void
    {
        try {
            // 调用合约转账
            // $txHash = $this->contractService->transferUsdt($withdraw->to_address, $withdraw->actual_amount);

            // 模拟转账（实际应调用合约）
            $txHash = '0x' . bin2hex(random_bytes(32));

            // 扣除余额
            $this->assetService->unfreezeUsdt($withdraw->user_id, $withdraw->amount);
            $this->assetService->deductUsdtBalance($withdraw->user_id, $withdraw->amount, '提现', $withdraw->id);

            // 更新订单状态
            $withdraw->status = WithdrawOrder::STATUS_COMPLETED;
            $withdraw->tx_hash = $txHash;
            $withdraw->completed_at = now();
            $withdraw->save();

            Log::info('USDT提现执行成功', [
                'withdraw_id' => $withdraw->id,
                'tx_hash' => $txHash,
            ]);
        } catch (\Exception $e) {
            $withdraw->status = WithdrawOrder::STATUS_FAILED;
            $withdraw->error_msg = $e->getMessage();
            $withdraw->save();

            Log::error('USDT提现执行失败', [
                'withdraw_id' => $withdraw->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * 执行CNY提现
     */
    protected function executeCnyWithdraw(WithdrawOrder $withdraw): void
    {
        try {
            // 实际应对接银行API转账
            // 这里模拟转账成功

            $asset = MemberAsset::where('user_id', $withdraw->user_id)->lockForUpdate()->first();
            $asset->cny_frozen = bcsub($asset->cny_frozen, $withdraw->amount, 2);
            $asset->cny_balance = bcsub($asset->cny_balance, $withdraw->amount, 2);
            $asset->save();

            // 记录日志
            $this->assetService->logAssetChange(
                $withdraw->user_id,
                'CNY',
                'DEDUCT',
                $withdraw->amount,
                bcadd($asset->cny_balance, $withdraw->amount, 2),
                $asset->cny_balance,
                null,
                '提现'
            );

            // 更新订单状态
            $withdraw->status = WithdrawOrder::STATUS_COMPLETED;
            $withdraw->completed_at = now();
            $withdraw->save();

            Log::info('CNY提现执行成功', [
                'withdraw_id' => $withdraw->id,
            ]);
        } catch (\Exception $e) {
            $withdraw->status = WithdrawOrder::STATUS_FAILED;
            $withdraw->error_msg = $e->getMessage();
            $withdraw->save();

            Log::error('CNY提现执行失败', [
                'withdraw_id' => $withdraw->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * 生成提现订单号
     */
    protected function generateOrderNo(): string
    {
        return 'WD' . date('YmdHis') . mt_rand(1000, 9999);
    }
}
