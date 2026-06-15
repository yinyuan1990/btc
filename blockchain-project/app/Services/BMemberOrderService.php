<?php

namespace App\Services;

use App\Models\EscrowOrder;
use App\Models\BMemberAccount;
use App\Models\BMemberBalanceLog;
use App\Services\Blockchain\BlockchainServiceFactory;
use App\Services\Blockchain\BlockchainServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * B端会员订单服务
 * 
 * 处理问题6：B端会员买卖USDT的完整流程
 * - 会员余额是账面数字
 * - 实际USDT在B端平台钱包
 * - 买单：合约释放USDT到平台钱包 → 增加会员账面余额
 * - 卖单：扣减会员账面余额 → 平台钱包向合约转账
 */
class BMemberOrderService
{
    protected $contractService;
    protected $memberAccountService;

    public function __construct(
        BMemberAccountService $memberAccountService
    ) {
        $this->memberAccountService = $memberAccountService;
        // 使用工厂类创建区块链服务
        $this->contractService = BlockchainServiceFactory::create();
    }

    /**
     * 客服审核通过买单 - 释放USDT到平台钱包并增加会员账面余额
     * 
     * 流程：
     * 1. 客服确认收到会员的CNY
     * 2. 调用合约释放USDT到B端平台钱包
     * 3. 增加会员账面USDT余额
     * 4. 记录余额变动日志
     * 5. 更新订单状态
     * 
     * @param int $orderId 订单ID
     * @param int $adminId 审核管理员ID
     * @return array
     */
    public function approveBuyOrder(int $orderId, int $adminId): array
    {
        try {
            return DB::transaction(function () use ($orderId, $adminId) {
                $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

                // 验证订单状态
                if ($order->status !== 'paid') {
                    throw new \Exception('订单状态不正确，当前状态：' . $order->status);
                }

                // 验证订单类型
                if ($order->type !== 'buy') {
                    throw new \Exception('订单类型不正确，当前类型：' . $order->type);
                }

                // 验证是否是B端会员订单
                if (!$order->b_member_account_id) {
                    throw new \Exception('不是B端会员订单');
                }

                Log::info('链下模式: B端会员买单审核(DB记账)', [
                    'order_id' => $orderId,
                    'amount' => $order->amount,
                    'member_account_id' => $order->b_member_account_id,
                ]);

                // 增加会员账面USDT余额
                $memberAccount = BMemberAccount::findOrFail($order->b_member_account_id);
                
                // 会员实际收到的USDT（扣除手续费后）
                $actualAmount = $order->actual_amount;

                // 增加余额
                $memberAccount->usdt_balance = bcadd($memberAccount->usdt_balance, $actualAmount, 6);
                $memberAccount->save();

                // 3. 记录余额变动日志
                BMemberBalanceLog::create([
                    'account_id' => $memberAccount->id,
                    'type' => 'buy_completed',
                    'amount' => $actualAmount,
                    'balance_before' => bcsub($memberAccount->usdt_balance, $actualAmount, 6),
                    'balance_after' => $memberAccount->usdt_balance,
                    'order_id' => $order->id,
                    'remark' => '买单完成，USDT已到账',
                ]);

                // 更新订单状态
                $order->status = 'completed';
                $order->completed_at = now();
                $order->approved_by = $adminId;
                $order->save();

                Log::info('B端会员买单审核通过(链下)', [
                    'order_id' => $orderId,
                    'member_account_id' => $memberAccount->id,
                    'usdt_amount' => $actualAmount,
                    'new_balance' => $memberAccount->usdt_balance,
                ]);

                return [
                    'success' => true,
                    'order_id' => $orderId,
                    'member_balance' => $memberAccount->usdt_balance,
                    'message' => '订单审核通过，USDT已到账',
                ];
            });
        } catch (\Exception $e) {
            Log::error('B端会员买单审核失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 客服审核通过卖单 - 释放USDT到承兑商并扣减会员账面余额
     * 
     * 流程：
     * 1. 客服确认承兑商已付CNY到平台
     * 2. 调用合约释放USDT到承兑商钱包
     * 3. 扣减会员冻结的USDT余额
     * 4. 记录余额变动日志
     * 5. 更新订单状态
     * 
     * @param int $orderId 订单ID
     * @param int $adminId 审核管理员ID
     * @return array
     */
    public function approveSellOrder(int $orderId, int $adminId): array
    {
        try {
            return DB::transaction(function () use ($orderId, $adminId) {
                $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

                // 验证订单状态
                if ($order->status !== 'paid') {
                    throw new \Exception('订单状态不正确，当前状态：' . $order->status);
                }

                // 验证订单类型
                if ($order->type !== 'sell') {
                    throw new \Exception('订单类型不正确，当前类型：' . $order->type);
                }

                // 验证是否是B端会员订单
                if (!$order->b_member_account_id) {
                    throw new \Exception('不是B端会员订单');
                }

                Log::info('链下模式: B端会员卖单审核(DB记账)', [
                    'order_id' => $orderId,
                    'amount' => $order->amount,
                    'member_account_id' => $order->b_member_account_id,
                ]);

                // 扣减会员冻结的USDT余额
                $memberAccount = BMemberAccount::findOrFail($order->b_member_account_id);
                
                // 扣减冻结余额
                if (bccomp($memberAccount->frozen_usdt, $order->amount, 6) < 0) {
                    throw new \Exception('冻结余额不足');
                }

                $memberAccount->frozen_usdt = bcsub($memberAccount->frozen_usdt, $order->amount, 6);
                $memberAccount->save();

                // 3. 记录余额变动日志
                BMemberBalanceLog::create([
                    'account_id' => $memberAccount->id,
                    'type' => 'sell_completed',
                    'amount' => '-' . $order->amount,
                    'balance_before' => bcadd($memberAccount->usdt_balance, $order->amount, 6),
                    'balance_after' => $memberAccount->usdt_balance,
                    'order_id' => $order->id,
                    'remark' => '卖单完成，USDT已扣除',
                ]);

                // 更新订单状态
                $order->status = 'completed';
                $order->completed_at = now();
                $order->approved_by = $adminId;
                $order->save();

                Log::info('B端会员卖单审核通过(链下)', [
                    'order_id' => $orderId,
                    'member_account_id' => $memberAccount->id,
                    'usdt_amount' => $order->amount,
                    'new_balance' => $memberAccount->usdt_balance,
                    'new_frozen' => $memberAccount->frozen_usdt,
                ]);

                return [
                    'success' => true,
                    'order_id' => $orderId,
                    'member_balance' => $memberAccount->usdt_balance,
                    'message' => '订单审核通过，USDT已释放给承兑商',
                ];
            });
        } catch (\Exception $e) {
            Log::error('B端会员卖单审核失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 取消买单 - 退回USDT到承兑商
     * 
     * @param int $orderId 订单ID
     * @param string $reason 取消原因
     * @return array
     */
    public function cancelBuyOrder(int $orderId, string $reason): array
    {
        try {
            return DB::transaction(function () use ($orderId, $reason) {
                $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

                Log::info('链下模式: 取消买单(DB回退)', ['order_id' => $orderId]);

                // 更新订单状态
                $order->status = 'cancelled';
                $order->cancel_reason = $reason;
                $order->cancelled_at = now();
                $order->save();

                return [
                    'success' => true,
                    'order_id' => $orderId,
                    'message' => '订单已取消',
                ];
            });
        } catch (\Exception $e) {
            Log::error('取消买单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 取消卖单 - 退回USDT到平台钱包并解冻会员余额
     * 
     * @param int $orderId 订单ID
     * @param string $reason 取消原因
     * @return array
     */
    public function cancelSellOrder(int $orderId, string $reason): array
    {
        try {
            return DB::transaction(function () use ($orderId, $reason) {
                $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

                Log::info('链下模式: 取消卖单(DB回退)', ['order_id' => $orderId]);

                // 解冻会员余额
                $memberAccount = BMemberAccount::findOrFail($order->b_member_account_id);
                $memberAccount->frozen_usdt = bcsub($memberAccount->frozen_usdt, $order->amount, 6);
                $memberAccount->usdt_balance = bcadd($memberAccount->usdt_balance, $order->amount, 6);
                $memberAccount->save();

                // 记录日志
                BMemberBalanceLog::create([
                    'account_id' => $memberAccount->id,
                    'type' => 'sell_cancelled',
                    'amount' => $order->amount,
                    'balance_before' => bcsub($memberAccount->usdt_balance, $order->amount, 6),
                    'balance_after' => $memberAccount->usdt_balance,
                    'order_id' => $order->id,
                    'remark' => '卖单取消，USDT已退回',
                ]);

                // 更新订单状态
                $order->status = 'cancelled';
                $order->cancel_reason = $reason;
                $order->cancelled_at = now();
                $order->save();

                return [
                    'success' => true,
                    'order_id' => $orderId,
                    'member_balance' => $memberAccount->usdt_balance,
                    'message' => '订单已取消，USDT已退回',
                ];
            });
        } catch (\Exception $e) {
            Log::error('取消卖单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
