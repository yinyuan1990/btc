<?php

namespace App\Services\Escrow;

use App\Models\User;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OtcMerchant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 风控服务
 * 自动检测异常行为并封禁用户/承兑商
 */
class RiskControlService
{
    /**
     * 检查用户是否应该被封禁
     * 规则：7天内取消订单超过10次 → 封禁24小时
     *      30天内取消订单超过30次 → 永久封禁
     */
    public function checkUserRisk($userId)
    {
        $sevenDaysAgo = now()->subDays(7);
        $thirtyDaysAgo = now()->subDays(30);
        
        // 7天内取消订单数
        $cancelCount7Days = EscrowOrder::where('member_id', $userId)
            ->where('status', 'cancelled')
            ->where('created_at', '>=', $sevenDaysAgo)
            ->count();
        
        // 30天内取消订单数
        $cancelCount30Days = EscrowOrder::where('member_id', $userId)
            ->where('status', 'cancelled')
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->count();
        
        // 7天内多次不支付
        $unpaidCount7Days = EscrowOrder::where('member_id', $userId)
            ->where('status', 'pending')
            ->where('created_at', '>=', $sevenDaysAgo)
            ->where('created_at', '<=', now()->subHours(2)) // 超过2小时未支付
            ->count();
        
        $user = User::find($userId);
        if (!$user) {
            return false;
        }
        
        // 规则1：7天内取消订单超过10次 → 封禁24小时
        if ($cancelCount7Days >= 10) {
            $this->banUser($userId, 24, '7天内取消订单超过10次');
            return true;
        }
        
        // 规则2：30天内取消订单超过30次 → 永久封禁
        if ($cancelCount30Days >= 30) {
            $this->banUser($userId, 0, '30天内取消订单超过30次，永久封禁');
            return true;
        }
        
        // 规则3：7天内多次不支付（超过5次）
        if ($unpaidCount7Days >= 5) {
            $this->banUser($userId, 24, '7天内多次发起订单不支付');
            return true;
        }
        
        return false;
    }
    
    /**
     * 检查承兑商是否应该被封禁
     * 规则：收到款不放行超过3次 → 封禁7天
     *      30天内超时10次 → 封禁7天
     */
    public function checkMerchantRisk($merchantId)
    {
        $thirtyDaysAgo = now()->subDays(30);
        
        $merchant = OtcMerchant::find($merchantId);
        if (!$merchant) {
            return false;
        }
        
        // 收到款但未放行的订单（超过2小时）
        $unreleasedCount = EscrowOrder::where('merchant_id', $merchantId)
            ->where('status', 'paid')
            ->where('paid_at', '<=', now()->subHours(2))
            ->count();
        
        // 30天内超时订单数
        $timeoutCount = EscrowOrder::where('merchant_id', $merchantId)
            ->where('status', 'timeout')
            ->where('created_at', '>=', $thirtyDaysAgo)
            ->count();
        
        // 规则1：收到款不放行超过3次 → 封禁7天
        if ($unreleasedCount >= 3) {
            $this->banMerchant($merchantId, 7, '收到款不放行超过3次');
            return true;
        }
        
        // 规则2：30天内超时10次 → 封禁7天
        if ($timeoutCount >= 10) {
            $this->banMerchant($merchantId, 7, '30天内订单超时10次');
            return true;
        }
        
        return false;
    }
    
    /**
     * 封禁用户
     */
    private function banUser($userId, $hours, $reason)
    {
        $user = User::find($userId);
        if (!$user) {
            return;
        }
        
        $user->status = 0; // 冻结
        $user->freeze_reason = $reason;
        if ($hours > 0) {
            $user->freeze_until = now()->addHours($hours);
        } else {
            $user->freeze_until = null; // 永久封禁
        }
        $user->save();
        
        Log::warning('用户被封禁', [
            'user_id' => $userId,
            'hours' => $hours,
            'reason' => $reason,
        ]);
    }
    
    /**
     * 封禁承兑商
     */
    private function banMerchant($merchantId, $days, $reason)
    {
        $merchant = OtcMerchant::find($merchantId);
        if (!$merchant) {
            return;
        }
        
        $merchant->status = 0; // 禁用
        $merchant->ban_reason = $reason;
        if ($days > 0) {
            $merchant->ban_until = now()->addDays($days);
        } else {
            $merchant->ban_until = null; // 永久封禁
        }
        $merchant->save();
        
        // 同时冻结关联用户
        if ($merchant->user_id) {
            $user = User::find($merchant->user_id);
            if ($user) {
                $user->status = 0;
                $user->freeze_reason = $reason;
                $user->freeze_until = $merchant->ban_until;
                $user->save();
            }
        }
        
        Log::warning('承兑商被封禁', [
            'merchant_id' => $merchantId,
            'days' => $days,
            'reason' => $reason,
        ]);
    }
    
    /**
     * 批量检查所有用户和承兑商
     */
    public function batchCheck()
    {
        // 检查所有活跃用户
        $users = User::where('status', 1)->get();
        foreach ($users as $user) {
            $this->checkUserRisk($user->user_id);
        }
        
        // 检查所有活跃承兑商
        $merchants = OtcMerchant::where('status', 1)->get();
        foreach ($merchants as $merchant) {
            $this->checkMerchantRisk($merchant->id);
        }
    }
}
