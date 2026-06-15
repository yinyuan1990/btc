<?php

namespace App\Services\Escrow;

use App\Models\Escrow\MemberAsset;
use App\Models\Escrow\AssetLog;
use Illuminate\Support\Facades\DB;

class MemberAssetService
{
    public function getAsset(int $userId): MemberAsset
    {
        return MemberAsset::getOrCreate($userId);
    }

    public function addUsdtBalance(int $userId, string $amount, string $remark = '', ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($userId, $amount, $remark, $orderId) {
            $asset = MemberAsset::lockForUpdate()->where('user_id', $userId)->first();
            if (!$asset) {
                $asset = MemberAsset::create(['user_id' => $userId]);
            }
            
            $beforeBalance = $asset->usdt_balance;
            $asset->usdt_balance = bcadd($asset->usdt_balance, $amount, 6);
            $result = $asset->save();
            
            if ($result) {
                $this->logAssetChange($userId, 'USDT', 'ADD', $amount, $beforeBalance, $asset->usdt_balance, $orderId, $remark);
            }
            
            return $result;
        });
    }

    public function deductUsdtBalance(int $userId, string $amount, string $remark = '', ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($userId, $amount, $remark, $orderId) {
            $asset = MemberAsset::lockForUpdate()->where('user_id', $userId)->first();
            if (!$asset || bccomp($asset->getAvailableUsdt(), $amount, 6) < 0) {
                return false;
            }
            
            $beforeBalance = $asset->usdt_balance;
            $asset->usdt_balance = bcsub($asset->usdt_balance, $amount, 6);
            $result = $asset->save();
            
            if ($result) {
                $this->logAssetChange($userId, 'USDT', 'DEDUCT', $amount, $beforeBalance, $asset->usdt_balance, $orderId, $remark);
            }
            
            return $result;
        });
    }

    public function freezeUsdt(int $userId, string $amount, ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($userId, $amount, $orderId) {
            $asset = MemberAsset::lockForUpdate()->where('user_id', $userId)->first();
            if (!$asset || bccomp($asset->getAvailableUsdt(), $amount, 6) < 0) {
                return false;
            }
            
            $beforeFrozen = $asset->usdt_frozen;
            $asset->usdt_frozen = bcadd($asset->usdt_frozen, $amount, 6);
            $result = $asset->save();
            
            if ($result) {
                $this->logAssetChange($userId, 'USDT', 'FREEZE', $amount, $beforeFrozen, $asset->usdt_frozen, $orderId);
            }
            
            return $result;
        });
    }

    public function unfreezeUsdt(int $userId, string $amount, ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($userId, $amount, $orderId) {
            $asset = MemberAsset::lockForUpdate()->where('user_id', $userId)->first();
            if (!$asset || bccomp($asset->usdt_frozen, $amount, 6) < 0) {
                return false;
            }
            
            $beforeFrozen = $asset->usdt_frozen;
            $asset->usdt_frozen = bcsub($asset->usdt_frozen, $amount, 6);
            $result = $asset->save();
            
            if ($result) {
                $this->logAssetChange($userId, 'USDT', 'UNFREEZE', $amount, $beforeFrozen, $asset->usdt_frozen, $orderId);
            }
            
            return $result;
        });
    }

    public function addCnyBalance(int $userId, string $amount, string $remark = '', ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($userId, $amount, $remark, $orderId) {
            $asset = MemberAsset::lockForUpdate()->where('user_id', $userId)->first();
            if (!$asset) {
                $asset = MemberAsset::create(['user_id' => $userId]);
            }
            
            $beforeBalance = $asset->cny_balance;
            $asset->cny_balance = bcadd($asset->cny_balance, $amount, 2);
            $result = $asset->save();
            
            if ($result) {
                $this->logAssetChange($userId, 'CNY', 'ADD', $amount, $beforeBalance, $asset->cny_balance, $orderId, $remark);
            }
            
            return $result;
        });
    }

    public function deductCnyBalance(int $userId, string $amount, string $remark = '', ?int $orderId = null): bool
    {
        return DB::transaction(function () use ($userId, $amount, $remark, $orderId) {
            $asset = MemberAsset::lockForUpdate()->where('user_id', $userId)->first();
            if (!$asset || bccomp($asset->getAvailableCny(), $amount, 2) < 0) {
                return false;
            }
            
            $beforeBalance = $asset->cny_balance;
            $asset->cny_balance = bcsub($asset->cny_balance, $amount, 2);
            $result = $asset->save();
            
            if ($result) {
                $this->logAssetChange($userId, 'CNY', 'DEDUCT', $amount, $beforeBalance, $asset->cny_balance, $orderId, $remark);
            }
            
            return $result;
        });
    }

    /**
     * 记录资产变动日志
     */
    public function logAssetChange(
        int $userId,
        string $assetType,
        string $changeType,
        string $amount,
        string $beforeBalance,
        string $afterBalance,
        ?int $orderId = null,
        ?string $remark = null
    ): void {
        AssetLog::create([
            'user_id' => $userId,
            'asset_type' => $assetType,
            'change_type' => $changeType,
            'amount' => $amount,
            'before_balance' => $beforeBalance,
            'after_balance' => $afterBalance,
            'order_id' => $orderId,
            'remark' => $remark,
        ]);
    }
}
