<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\AgentCommission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AgentCommissionService
{
    /**
     * 订单完成时计算佣金
     */
    public function calculateCommissionOnOrderComplete($orderId, $orderAmount, $userId)
    {
        try {
            // 获取用户的邀请码
            $user = User::find($userId);
            if (!$user || !$user->invite_code) {
                return;
            }

            // 查找代理
            $agent = Agent::where('agent_code', $user->invite_code)
                ->where('status', 1)
                ->first();

            if (!$agent) {
                return;
            }

            // 获取佣金配置
            $config = DB::table('system_config')
                ->where('key', 'agent_commission_config')
                ->first();

            $commissionRate = $config 
                ? json_decode($config->value, true)['commission_rate'] ?? 0.1
                : 0.1;

            // 计算佣金金额
            $commissionAmount = $orderAmount * $commissionRate;

            // 创建佣金记录
            AgentCommission::create([
                'agent_id' => $agent->id,
                'user_id' => $userId,
                'order_id' => $orderId,
                'order_amount' => $orderAmount,
                'commission_rate' => $commissionRate,
                'commission_amount' => $commissionAmount,
                'status' => 'pending',
                'created_at' => now(),
            ]);

            Log::info("代理佣金计算成功", [
                'agent_id' => $agent->id,
                'order_id' => $orderId,
                'commission_amount' => $commissionAmount,
            ]);

        } catch (\Exception $e) {
            Log::error("代理佣金计算失败: " . $e->getMessage(), [
                'order_id' => $orderId,
                'user_id' => $userId,
            ]);
        }
    }

    /**
     * 结算佣金（定时任务调用）
     */
    public function settleCommissions()
    {
        try {
            // 获取待结算的佣金记录
            $pendingCommissions = AgentCommission::where('status', 'pending')
                ->get();

            foreach ($pendingCommissions as $commission) {
                DB::beginTransaction();
                try {
                    // 更新佣金状态
                    $commission->status = 'settled';
                    $commission->settled_at = now();
                    $commission->save();

                    // 更新代理余额
                    $agent = Agent::find($commission->agent_id);
                    if ($agent) {
                        $agent->total_commission += $commission->commission_amount;
                        $agent->available_balance += $commission->commission_amount;
                        $agent->save();
                    }

                    DB::commit();

                    Log::info("佣金结算成功", [
                        'commission_id' => $commission->id,
                        'agent_id' => $commission->agent_id,
                        'amount' => $commission->commission_amount,
                    ]);

                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::error("佣金结算失败: " . $e->getMessage(), [
                        'commission_id' => $commission->id,
                    ]);
                }
            }

            return [
                'success' => true,
                'settled_count' => $pendingCommissions->count(),
            ];

        } catch (\Exception $e) {
            Log::error("佣金结算任务失败: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 处理代理提现
     */
    public function processWithdrawal($agentId, $amount)
    {
        DB::beginTransaction();
        try {
            $agent = Agent::find($agentId);

            if (!$agent) {
                throw new \Exception('代理不存在');
            }

            if ($agent->available_balance < $amount) {
                throw new \Exception('余额不足');
            }

            // 扣除可用余额
            $agent->available_balance -= $amount;
            $agent->save();

            DB::commit();

            Log::info("代理提现成功", [
                'agent_id' => $agentId,
                'amount' => $amount,
            ]);

            return [
                'success' => true,
                'remaining_balance' => $agent->available_balance,
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("代理提现失败: " . $e->getMessage(), [
                'agent_id' => $agentId,
                'amount' => $amount,
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
