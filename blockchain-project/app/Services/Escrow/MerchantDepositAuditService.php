<?php

namespace App\Services\Escrow;

use App\Models\DepositRecord;
use App\Models\WithdrawalRecord;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\AssetLog;
use App\Services\ConfigService;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MerchantDepositAuditService
{
    protected $configService;

    public function __construct(ConfigService $configService)
    {
        $this->configService = $configService;
    }

    protected function logMerchantDeposit(int $userId, string $changeType, string $amount, string $before, string $after, ?string $remark = null): void
    {
        AssetLog::create([
            'user_id' => $userId,
            'asset_type' => 'DEPOSIT',
            'change_type' => $changeType,
            'amount' => $amount,
            'before_balance' => $before,
            'after_balance' => $after,
            'remark' => $remark,
        ]);
    }

    /**
     * 提交保证金充值申请（人工链上入金）
     */
    public function applyDeposit(int $userId, array $data): DepositRecord
    {
        return DB::transaction(function () use ($userId, $data) {
            // 简单防重复：同一 tx_hash 不可重复
            if (!empty($data['tx_hash'])) {
                $exists = DepositRecord::where('tx_hash', $data['tx_hash'])->exists();
                if ($exists) {
                    throw new \Exception('该交易哈希已提交，无需重复提交');
                }
            }

            $record = DepositRecord::create([
                'user_id' => $userId,
                'chain' => $data['chain'] ?? 'TRC20',
                'tx_hash' => $data['tx_hash'] ?? null,
                'from_address' => $data['from_address'] ?? '',
                'to_address' => $data['to_address'] ?? '',
                'amount' => $data['amount'],
                'status' => DepositRecord::STATUS_PENDING,
            ]);

            return $record;
        });
    }

    /**
     * 链上验证充值交易
     */
    public function verifyDepositOnChain(int $recordId): array
    {
        $record = DepositRecord::findOrFail($recordId);

        if (empty($record->tx_hash)) {
            return ['verified' => false, 'error' => '未提供交易哈希'];
        }

        try {
            $blockchain = BlockchainServiceFactory::create();
            $platformAddress = trim((string)config('blockchain.tron.platform_address'));
            $recordTo = trim((string)($record->to_address ?? ''));
            if ($recordTo !== '' && $platformAddress !== '' && $recordTo !== $platformAddress) {
                return ['verified' => false, 'error' => '申请中的收款地址与平台官方地址不一致，无法通过链上核验'];
            }

            $expectedTo = $platformAddress !== '' ? $platformAddress : $recordTo;
            if ($expectedTo === '') {
                return ['verified' => false, 'error' => '系统未配置平台收款地址'];
            }

            $result = $blockchain->verifyTrc20Transfer(
                $record->tx_hash,
                $expectedTo,
                (string)$record->amount
            );

            $submittedFrom = trim((string)($record->from_address ?? ''));
            if ($result['verified'] && $submittedFrom !== '' && !empty($result['from'])) {
                if ($submittedFrom !== trim((string)$result['from'])) {
                    $result['verified'] = false;
                    $result['error'] = '填写的付款地址与链上实际转出地址不一致；从交易所提现时付款方多为平台地址，请清空「付款钱包」后仅提交哈希重新申请';
                }
            }

            // 保存验证结果到记录
            $record->chain_verified = $result['verified'] ? 1 : 0;
            $record->chain_verify_result = json_encode($result, JSON_UNESCAPED_UNICODE);
            $record->from_address = $result['from'] ?: $record->from_address;
            $record->to_address = $result['to'] ?: $record->to_address;
            $record->save();

            return $result;
        } catch (\Exception $e) {
            Log::error('链上验证异常', ['record_id' => $recordId, 'error' => $e->getMessage()]);
            return ['verified' => false, 'error' => '验证异常: ' . $e->getMessage()];
        }
    }

    /**
     * 管理员审核充值
     */
    public function reviewDeposit(int $recordId, bool $approved): DepositRecord
    {
        $record = DepositRecord::findOrFail($recordId);

        // 审核通过时，必须通过链上验证，无例外
        if ($approved) {
            if (empty($record->tx_hash)) {
                throw new \Exception('承兑商未提供交易哈希(tx_hash)，无法审核通过。请要求承兑商先转账并补充哈希。');
            }

            // 如果尚未验证或之前验证失败，重新验证
            if ($record->chain_verified !== 1) {
                $verify = $this->verifyDepositOnChain($recordId);
                if (!$verify['verified']) {
                    throw new \Exception('链上验证未通过: ' . ($verify['error'] ?? '未知原因') . '。请确认交易已上链确认。');
                }
            }
        }

        $record = DB::transaction(function () use ($recordId, $approved) {
            $record = DepositRecord::lockForUpdate()->findOrFail($recordId);
            if ($record->status !== DepositRecord::STATUS_PENDING) {
                throw new \Exception('当前状态不可审核');
            }

            if ($approved) {
                $record->status = DepositRecord::STATUS_CONFIRMED;
                $record->confirmed_at = now();

                $merchant = OtcMerchant::lockForUpdate()->where('user_id', $record->user_id)->first();
                if ($merchant) {
                    $beforeDep = (string) $merchant->deposit_amount;
                    $merchant->deposit_amount = bcadd($merchant->deposit_amount, (string)$record->amount, 6);
                    if (!$merchant->deposit_time) {
                        $merchant->deposit_time = now();
                    }
                    $merchant->save();
                    $this->logMerchantDeposit(
                        $record->user_id, 'DEPOSIT_IN', (string) $record->amount,
                        $beforeDep, (string) $merchant->deposit_amount,
                        '保证金充值'
                    );
                }
            } else {
                $record->status = DepositRecord::STATUS_FAILED;
            }
            $record->save();

            return $record;
        });

        // 链下模式: 不再充入合约，DB即唯一数据源
        if ($approved && $record->status === DepositRecord::STATUS_CONFIRMED) {
            Log::info('保证金审核通过(链下模式), DB已入账', [
                'record_id' => $record->id,
                'amount' => $record->amount,
            ]);
        }

        return $record;
    }

    /**
     * 将保证金从平台钱包充入 Escrow 合约的商户池
     * approve USDT → depositMerchant
     */
    private function depositToContract(string $amount, int $merchantId): array
    {
        $result = ['approve' => null, 'deposit' => null, 'success' => false];

        try {
            $blockchain = BlockchainServiceFactory::create();

            Log::info('合约充值(补充): Step1 approve USDT', ['merchant_id' => $merchantId, 'amount' => $amount]);
            $approveResult = $blockchain->approveUsdtToEscrow($amount);
            $result['approve'] = $approveResult;

            if (!$approveResult['success']) {
                Log::error('合约充值(补充): approve 失败', ['merchant_id' => $merchantId, 'error' => $approveResult['error'] ?? '']);
                return $result;
            }

            sleep(3);

            Log::info('合约充值(补充): Step2 depositMerchant', ['merchant_id' => $merchantId, 'amount' => $amount]);
            $depositResult = $blockchain->depositMerchantPool($amount);
            $result['deposit'] = $depositResult;

            if ($depositResult['success']) {
                $result['success'] = true;
                Log::info('合约充值(补充)成功', [
                    'merchant_id' => $merchantId,
                    'amount' => $amount,
                    'approve_tx' => $approveResult['txHash'] ?? '',
                    'deposit_tx' => $depositResult['txHash'] ?? '',
                ]);
            } else {
                Log::error('合约充值(补充): depositMerchant 失败', [
                    'merchant_id' => $merchantId,
                    'error' => $depositResult['error'] ?? '',
                ]);
            }
        } catch (\Exception $e) {
            Log::error('合约充值(补充)异常', ['merchant_id' => $merchantId, 'error' => $e->getMessage()]);
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * 提交保证金提现申请
     */
    public function applyWithdrawal(int $userId, array $data): WithdrawalRecord
    {
        return DB::transaction(function () use ($userId, $data) {
            $merchant = OtcMerchant::lockForUpdate()->where('user_id', $userId)->first();
            if (!$merchant) {
                throw new \Exception('您不是承兑商');
            }
            if ($merchant->pendingOrders()->count() > 0) {
                throw new \Exception('存在未完成订单，无法申请提现保证金');
            }

            $pendingWithdrawals = WithdrawalRecord::where('user_id', $userId)
                ->where('status', WithdrawalRecord::STATUS_PENDING)
                ->sum('amount');
            $available = bcsub((string)$merchant->deposit_amount, (string)$pendingWithdrawals, 6);

            if (bccomp($available, (string)$data['amount'], 6) < 0) {
                throw new \Exception('可用保证金不足（已有待审核的退还申请 ' . $pendingWithdrawals . ' USDT）');
            }

            $feeResult = $this->configService->calculateRefundFee($data['amount']);

            $record = WithdrawalRecord::create([
                'user_id' => $userId,
                'chain' => $data['chain'] ?? 'TRC20',
                'to_address' => $data['to_address'],
                'amount' => $data['amount'],
                'gas_fee' => $data['gas_fee'] ?? 0,
                'actual_amount' => $feeResult['actual_amount'],
                'status' => WithdrawalRecord::STATUS_PENDING,
            ]);

            return $record;
        });
    }

    /**
     * 管理员审核提现
     */
    public function reviewWithdrawal(int $recordId, bool $approved, ?string $rejectReason = null): WithdrawalRecord
    {
        $record = DB::transaction(function () use ($recordId, $approved, $rejectReason) {
            $record = WithdrawalRecord::lockForUpdate()->findOrFail($recordId);
            if ($record->status !== WithdrawalRecord::STATUS_PENDING) {
                throw new \Exception('当前状态不可审核');
            }

            if ($approved) {
                $record->status = WithdrawalRecord::STATUS_APPROVED;
                $record->approved_at = now();

                $merchant = OtcMerchant::lockForUpdate()->where('user_id', $record->user_id)->first();
                if ($merchant) {
                    if (bccomp($merchant->deposit_amount, (string)$record->amount, 6) < 0) {
                        throw new \Exception('承兑商保证金余额不足，无法通过审核');
                    }
                    $beforeDep = (string) $merchant->deposit_amount;
                    $merchant->deposit_amount = bcsub($merchant->deposit_amount, (string)$record->amount, 6);
                    $merchant->save();
                    $this->logMerchantDeposit(
                        $record->user_id, 'DEPOSIT_OUT', (string) $record->amount,
                        $beforeDep, (string) $merchant->deposit_amount,
                        '保证金提取'
                    );
                }
            } else {
                $record->status = WithdrawalRecord::STATUS_REJECTED;
                $record->reject_reason = $rejectReason ?: '审核拒绝';
            }
            $record->save();

            return $record;
        });

        if ($approved && $record->status === WithdrawalRecord::STATUS_APPROVED) {
            $this->executeWithdrawalTransfer($record);
        }

        return $record;
    }

    /**
     * 审核通过后自动链上转账 USDT 给承兑商
     */
    private function executeWithdrawalTransfer(WithdrawalRecord $record): void
    {
        try {
            $record->status = WithdrawalRecord::STATUS_PROCESSING;
            $record->save();

            $blockchain = BlockchainServiceFactory::create();
            $txHash = $blockchain->transferUsdt($record->to_address, (string)$record->actual_amount);

            $record->tx_hash = $txHash;
            $record->status = WithdrawalRecord::STATUS_COMPLETED;
            $record->completed_at = now();
            $record->save();

            Log::info('保证金提现: 链上转账成功', [
                'record_id' => $record->id,
                'to' => $record->to_address,
                'amount' => $record->amount,
                'actual_amount' => $record->actual_amount,
                'tx_hash' => $txHash,
            ]);
        } catch (\Exception $e) {
            Log::error('保证金提现: 链上转账失败（DB已扣减，需人工处理）', [
                'record_id' => $record->id,
                'to' => $record->to_address,
                'amount' => $record->actual_amount,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 管理员手动重试提现链上转账
     */
    public function retryWithdrawalTransfer(int $recordId): WithdrawalRecord
    {
        $record = WithdrawalRecord::findOrFail($recordId);

        if (!empty($record->tx_hash)) {
            throw new \Exception('该记录已有链上交易哈希（' . $record->tx_hash . '），无需重试');
        }

        if (!in_array($record->status, [WithdrawalRecord::STATUS_APPROVED, WithdrawalRecord::STATUS_PROCESSING])) {
            throw new \Exception('只有"已通过"或"处理中"状态的记录可以重试转账');
        }

        $this->executeWithdrawalTransfer($record);

        return $record->fresh();
    }
}

