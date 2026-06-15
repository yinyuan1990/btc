<?php

namespace App\Services;

use App\Models\Escrow\OtcMerchant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 承兑商余额服务（链下模式 - 纯DB操作）
 */
class MerchantBalanceService
{
    /**
     * 检查承兑商是否有足够的可用余额（基于DB保证金）
     */
    public function hasEnoughBalance(OtcMerchant $merchant, float $amount): bool
    {
        $merchant->refresh();
        return bccomp((string) $merchant->deposit_amount, (string) $amount, 6) >= 0;
    }

    /**
     * 获取承兑商可用余额（DB保证金）
     */
    public function getAvailableBalance(OtcMerchant $merchant): float
    {
        $merchant->refresh();
        return (float) $merchant->deposit_amount;
    }

    /**
     * 锁定余额（创建订单时）- 纯DB操作
     */
    public function lockBalance(OtcMerchant $merchant, float $amount, int $orderId): bool
    {
        try {
            $merchant->refresh();

            if (bccomp((string) $merchant->deposit_amount, (string) $amount, 6) < 0) {
                throw new \Exception('可用余额不足');
            }

            Log::info('链下模式: 锁定承兑商余额(DB)', [
                'merchant_id' => $merchant->id,
                'amount' => $amount,
                'order_id' => $orderId,
                'deposit_before' => $merchant->deposit_amount,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('锁定承兑商余额失败', [
                'merchant_id' => $merchant->id,
                'amount' => $amount,
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 释放余额（订单完成时）- 纯DB操作，实际扣减在 EscrowOrderService::releaseOrder 中完成
     */
    public function releaseBalance(int $orderId, string $recipientAddress = ''): bool
    {
        Log::info('链下模式: 释放余额(DB记账)', [
            'order_id' => $orderId,
        ]);

        return true;
    }

    /**
     * 解锁余额（订单取消时）- 纯DB操作，实际退还在 EscrowOrderService::cancelOrder 中完成
     */
    public function unlockBalance(int $orderId, OtcMerchant $merchant): bool
    {
        Log::info('链下模式: 解锁余额(DB回退)', [
            'merchant_id' => $merchant->id,
            'order_id' => $orderId,
        ]);

        return true;
    }

    /**
     * 批量同步所有承兑商余额（链下模式无需链上同步，直接返回）
     */
    public function syncAllMerchants(): int
    {
        Log::info('链下模式: syncAllMerchants 跳过，DB即为唯一数据源');
        return 0;
    }
}
