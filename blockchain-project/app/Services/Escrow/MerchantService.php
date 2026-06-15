<?php

namespace App\Services\Escrow;

use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\ProfitShare;
use App\Services\ConfigService;
use Illuminate\Support\Facades\DB;

class MerchantService
{
    protected ContractService $contractService;
    protected ConfigService $configService;

    public function __construct(
        ContractService $contractService,
        ConfigService $configService
    ) {
        $this->contractService = $contractService;
        $this->configService = $configService;
    }

    /**
     * 创建挂单
     */
    public function createListing(int $merchantId, array $data): MerchantListing
    {
        return DB::transaction(function () use ($merchantId, $data) {
            $merchant = OtcMerchant::lockForUpdate()->findOrFail($merchantId);

            if (!$merchant->isActive()) {
                throw new \Exception('承兑商状态不允许创建挂单');
            }
            if ((int)($merchant->global_switch_status ?? 1) !== 1) {
                throw new \Exception('全局开关已关闭，无法创建挂单');
            }

            $listingType = $data['type'] ?? null;

            // 卖出挂单（承兑商卖U）需要保证金，买入挂单（承兑商买U，出CNY）不需要
            if ((int)$listingType === MerchantListing::TYPE_SELL) {
                $config = $this->configService->getDepositConfig();
                $minDeposit = (string)$config['min_deposit'];

                if (bccomp($merchant->deposit_amount, $minDeposit, 6) < 0) {
                    throw new \Exception('保证金不足，最低需要 ' . $minDeposit . ' USDT');
                }

                if ($config['forbid_order']) {
                    $minFreeze = (string)$config['min_freeze'];
                    if (bccomp($merchant->deposit_amount, $minFreeze, 6) < 0) {
                        throw new \Exception('保证金余额不足，无法创建挂单（最低需要 ' . $minFreeze . ' USDT）');
                    }
                }
            }

            $payMethods = $data['payment_method'] ?? 'bank';
            if (is_array($payMethods)) {
                $payMethods = implode(',', $payMethods);
            }
            $methodList = array_filter(array_map('trim', explode(',', $payMethods)));
            if (empty($methodList)) {
                throw new \Exception('请选择至少一种收款方式');
            }
            $typeNames = ['bank' => '银行卡', 'alipay' => '支付宝', 'wechat' => '微信'];
            foreach ($methodList as $pm) {
                $payTypeForQuery = $pm === 'bank' ? 'bank_card' : $pm;
                $payment = \DB::table('user_payments')
                    ->where('user_id', $merchant->user_id)
                    ->where('pay_type', $payTypeForQuery)
                    ->first();
                $typeName = $typeNames[$pm] ?? $pm;
                if (!$payment) {
                    throw new \Exception("请先在「收款方式」中添加{$typeName}收款账户，再创建挂单");
                }
                if ((int)$payment->status !== 1) {
                    throw new \Exception("请先在「收款方式」中启用{$typeName}收款账户，再创建挂单");
                }
            }

            return MerchantListing::create([
                'merchant_id' => $merchantId,
                'type' => $data['type'],
                'payment_method' => $payMethods,
                'price' => $data['price'],
                'min_amount' => $data['min_amount'],
                'max_amount' => $data['max_amount'],
                'available_amount' => $data['available_amount'],
                'traded_amount' => '0',
                'status' => MerchantListing::STATUS_ACTIVE,
            ]);
        });
    }

    /**
     * 更新挂单
     */
    public function updateListing(int $listingId, array $data): MerchantListing
    {
        return DB::transaction(function () use ($listingId, $data) {
            $listing = MerchantListing::lockForUpdate()->findOrFail($listingId);

            $listing->fill($data);
            $listing->save();

            return $listing;
        });
    }

    /**
     * 停用挂单
     */
    public function deactivateListing(int $listingId): bool
    {
        return DB::transaction(function () use ($listingId) {
            $listing = MerchantListing::lockForUpdate()->findOrFail($listingId);
            $listing->status = MerchantListing::STATUS_INACTIVE;
            return $listing->save();
        });
    }

    /**
     * 缴纳保证金
     */
    public function depositMargin(int $merchantId, string $amount): bool
    {
        return DB::transaction(function () use ($merchantId, $amount) {
            $merchant = OtcMerchant::lockForUpdate()->findOrFail($merchantId);

            // 从配置读取最低保证金
            $config = $this->configService->getDepositConfig();
            $minDeposit = (string)$config['min_deposit'];

            // 验证最低保证金
            $totalDeposit = bcadd($merchant->deposit_amount, $amount, 6);
            if (bccomp($totalDeposit, $minDeposit, 6) < 0) {
                throw new \Exception('保证金总额不能低于 ' . $minDeposit . ' USDT');
            }

            // 调用合约
            $this->contractService->depositMargin($merchant->wallet_address, $amount);

            $merchant->deposit_amount = $totalDeposit;
            if (!$merchant->deposit_time) {
                $merchant->deposit_time = now();
            }
            $merchant->status = OtcMerchant::STATUS_ACTIVE;

            return $merchant->save();
        });
    }

    /**
     * 申请退还保证金
     */
    public function requestWithdrawMargin(int $merchantId): bool
    {
        return DB::transaction(function () use ($merchantId) {
            $merchant = OtcMerchant::lockForUpdate()->findOrFail($merchantId);

            if ($merchant->pendingOrders()->count() > 0) {
                throw new \Exception('存在未完成订单，无法申请退还保证金');
            }

            // 调用合约
            $this->contractService->requestWithdrawMargin($merchant->wallet_address);

            $merchant->withdraw_request_time = now();
            $merchant->status = OtcMerchant::STATUS_WITHDRAWING;

            // 停用所有挂单
            MerchantListing::where('merchant_id', $merchantId)
                ->update(['status' => MerchantListing::STATUS_INACTIVE]);

            return $merchant->save();
        });
    }

    /**
     * 执行退还保证金
     */
    public function executeWithdrawMargin(int $merchantId): bool
    {
        return DB::transaction(function () use ($merchantId) {
            $merchant = OtcMerchant::lockForUpdate()->findOrFail($merchantId);

            // 从配置读取审核时间
            $config = $this->configService->getDepositConfig();
            $refundDays = $config['refund_days'];

            if (!$merchant->canWithdrawDeposit()) {
                throw new \Exception("未满足退还条件（需等待{$refundDays}天且无未完成订单）");
            }

            // 计算退还手续费
            $feeResult = $this->configService->calculateRefundFee($merchant->deposit_amount);
            
            // 调用合约
            $this->contractService->executeWithdrawMargin($merchant->wallet_address);

            $withdrawAmount = $merchant->deposit_amount;
            $merchant->deposit_amount = '0';
            $merchant->status = OtcMerchant::STATUS_PENDING;
            $merchant->withdraw_request_time = null;

            // 记录手续费（这里可以扩展记录到财务表）
            \Log::info("Merchant withdraw margin", [
                'merchant_id' => $merchantId,
                'withdraw_amount' => $withdrawAmount,
                'fee' => $feeResult['fee'],
                'actual_amount' => $feeResult['actual_amount'],
            ]);

            return $merchant->save();
        });
    }

    /**
     * 检查是否可以退还保证金
     */
    public function canWithdrawMargin(int $merchantId): array
    {
        $merchant = OtcMerchant::findOrFail($merchantId);
        
        // 从配置读取审核时间
        $config = $this->configService->getDepositConfig();
        $refundDays = $config['refund_days'];
        $waitHours = $refundDays * 24;

        $canWithdraw = $merchant->canWithdrawDeposit();
        $pendingOrderCount = $merchant->pendingOrders()->count();
        $waitHoursRemaining = 0;

        if ($merchant->withdraw_request_time) {
            $canWithdrawAt = $merchant->withdraw_request_time->addHours($waitHours);
            if (now()->lt($canWithdrawAt)) {
                $waitHoursRemaining = now()->diffInHours($canWithdrawAt, false);
            }
        }

        // 计算退还手续费
        $feeResult = $this->configService->calculateRefundFee($merchant->deposit_amount);

        return [
            'can_withdraw' => $canWithdraw,
            'pending_order_count' => $pendingOrderCount,
            'wait_hours_remaining' => max(0, $waitHoursRemaining),
            'wait_days' => $refundDays,
            'deposit_amount' => $merchant->deposit_amount,
            'fee_rate' => $feeResult['fee_rate'],
            'fee' => $feeResult['fee'],
            'actual_amount' => $feeResult['actual_amount'],
        ];
    }
}
