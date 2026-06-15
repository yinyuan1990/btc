<?php

namespace App\Services\Escrow;

// 注意：B端API使用的 EscrowOrder 可能有不同的字段结构
// 这里使用通用方式访问订单属性
use App\Models\BMerchant;
use App\Models\BMerchantOrderMapping;
use App\Models\BMemberAccount;
use App\Services\Blockchain\ContractService;
use App\Services\AgentCommissionService;
use App\Services\ProfitShareService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 资金分配服务
 * 处理订单完成时的USDT分配：平台分成、承兑商利润、代理商佣金、会员到账
 */
class FundDistributionService
{
    protected $contractService;
    protected $agentCommissionService;
    protected $profitShareService;

    public function __construct(
        ContractService $contractService,
        AgentCommissionService $agentCommissionService,
        ProfitShareService $profitShareService
    ) {
        $this->contractService = $contractService;
        $this->agentCommissionService = $agentCommissionService;
        $this->profitShareService = $profitShareService;
    }

    /**
     * 分配订单资金
     * 
     * @param mixed $order 订单（可能是 EscrowOrder 或 Escrow\EscrowOrder）
     * @return array 分配结果
     */
    public function distributeFunds($order): array
    {
        return DB::transaction(function () use ($order) {
            // 1. 计算分配金额
            $distribution = $this->calculateDistribution($order);

            // 2. 调用智能合约分配USDT
            $txHash = $this->contractService->releaseUSDTWithDistribution(
                $order->id,
                $distribution
            );

            // 3. 记录分配明细
            $this->recordDistribution($order, $distribution, $txHash);

            // 4. 计算代理商佣金（如果有）
            if ($order->member_id) {
                $this->agentCommissionService->calculateCommissionOnOrderComplete(
                    $order->id,
                    $order->cny_amount,
                    $order->member_id
                );
            }

            // 5. 分配平台手续费分润
            if (isset($distribution['platform_fee_cny']) && bccomp($distribution['platform_fee_cny'], '0', 2) > 0) {
                $this->profitShareService->distributeFee(
                    $order->id,
                    (string)$distribution['platform_fee_cny'],
                    ($order->type == 'buy' || $order->order_type == 1) ? 'buy' : 'sell'
                );
            }

            Log::info('订单资金分配完成', [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'distribution' => $distribution,
                'tx_hash' => $txHash,
            ]);

            return [
                'success' => true,
                'tx_hash' => $txHash,
                'distribution' => $distribution,
            ];
        });
    }

    /**
     * 计算分配金额
     * 
     * @param EscrowOrder $order 订单
     * @return array 分配明细
     */
    protected function calculateDistribution(EscrowOrder $order): array
    {
        // 兼容不同的字段名
        $usdtAmount = (string)($order->usdt_amount ?? $order->amount ?? '0');
        $cnyAmount = (string)($order->cny_amount ?? $order->total_price ?? '0');
        $fee = (string)($order->fee ?? '0');

        // 获取B端平台费率配置（通过订单映射查找）
        $bMerchant = null;
        $mapping = BMerchantOrderMapping::where('order_id', $order->id)->first();
        if ($mapping) {
            $bMerchant = BMerchant::find($mapping->merchant_id);
        }

        // 计算平台手续费（从CNY金额中扣除）
        $platformFeeUsdt = '0'; // 平台手续费通常是CNY，这里先设为0
        $platformFeeCny = $fee; // 平台手续费就是订单的fee字段

        // 计算承兑商利润（如果有汇率差）
        $merchantProfitUsdt = '0';
        $merchantProfitCny = '0';
        
        // 如果是买单：会员买USDT，承兑商卖USDT
        // 承兑商利润 = 汇率差（如果有）
        $orderType = $order->order_type ?? $order->type ?? null;
        if ($orderType == 'buy' || $orderType == 1 || $orderType == EscrowOrder::TYPE_BUY) {
            // 买单：会员支付CNY，获得USDT
            // 承兑商利润通常是汇率差，这里先设为0，实际应该根据汇率配置计算
            $merchantProfitUsdt = '0';
        } else {
            // 卖单：会员卖USDT，获得CNY
            // 承兑商利润通常是汇率差
            $merchantProfitUsdt = '0';
        }

        // 会员实际到账金额
        $memberAmountUsdt = $usdtAmount; // 会员实际获得的USDT数量
        $memberAmountCny = bcsub($cnyAmount, $fee, 2); // 会员实际获得的CNY（扣除手续费）

        // 获取会员钱包地址（用于分配）
        $memberWalletAddress = null;
        
        // 优先检查是否是B端订单（通过b_member_account_id）
        if (isset($order->b_member_account_id) && $order->b_member_account_id) {
            $memberAccount = BMemberAccount::find($order->b_member_account_id);
            if ($memberAccount) {
                // B端会员账户可能没有钱包地址字段，需要从其他渠道获取
                // 或者B端订单不需要链上转账，只需要更新账户余额
                // 这里先设为null，如果需要链上转账，需要从B端平台配置获取
                $memberWalletAddress = $memberAccount->usdt_wallet_address ?? null;
            }
        }
        
        // 如果不是B端订单，尝试从普通用户获取
        if (!$memberWalletAddress) {
            $memberId = $order->member_id ?? $order->buyer_id ?? $order->seller_id ?? null;
            if ($memberId) {
                // 尝试通过关系获取会员
                if (method_exists($order, 'member') && $order->member) {
                    $member = $order->member;
                    $memberWalletAddress = $member->usdt_wallet_address ?? null;
                } else {
                    // 如果没有关系，直接查询
                    $member = \App\Models\User::where('user_id', $memberId)->first();
                    if ($member) {
                        $memberWalletAddress = $member->usdt_wallet_address ?? null;
                    }
                }
            }
        }

        // 获取承兑商钱包地址
        $merchantWalletAddress = null;
        if ($order->merchant_id) {
            $merchant = $order->merchant;
            if ($merchant) {
                $merchantWalletAddress = $merchant->wallet_address ?? null;
            }
        }

        // 平台钱包地址（从环境变量获取）
        $platformWalletAddress = env('PLATFORM_WALLET_ADDRESS');

        return [
            // 分配金额（USDT）
            'total_usdt' => $usdtAmount,
            'member_usdt' => $memberAmountUsdt,
            'merchant_profit_usdt' => $merchantProfitUsdt,
            'platform_fee_usdt' => $platformFeeUsdt,
            
            // 分配金额（CNY，用于记录）
            'total_cny' => $cnyAmount,
            'member_cny' => $memberAmountCny,
            'platform_fee_cny' => $platformFeeCny,
            'merchant_profit_cny' => $merchantProfitCny,
            
            // 钱包地址
            'member_wallet' => $memberWalletAddress,
            'merchant_wallet' => $merchantWalletAddress,
            'platform_wallet' => $platformWalletAddress,
            
            // 订单信息
            'order_type' => $order->order_type ?? $order->type ?? null,
            'order_id' => $order->id,
        ];
    }

    /**
     * 记录分配明细
     * 
     * @param EscrowOrder $order 订单
     * @param array $distribution 分配明细
     * @param string $txHash 交易哈希
     */
    protected function recordDistribution(EscrowOrder $order, array $distribution, string $txHash): void
    {
        // 创建分配记录表（如果不存在，先记录到订单表）
        // 这里可以扩展为独立的分配记录表
        
        // 更新订单的分配信息
        $order->update([
            'chain_tx_hash' => $txHash,
            // 可以添加分配字段到订单表
            // 'distribution_data' => json_encode($distribution),
        ]);

        Log::info('资金分配记录已保存', [
            'order_id' => $order->id,
            'distribution' => $distribution,
        ]);
    }
}
