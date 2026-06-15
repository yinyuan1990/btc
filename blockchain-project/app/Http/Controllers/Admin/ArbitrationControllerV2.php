<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\ApiController;
use App\Models\EscrowOrder;
use App\Services\Blockchain\ContractService;
use App\Services\BMemberAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 仲裁控制器 V2
 * 
 * 问题1解决：客服裁决只有两种结果
 * 1. 退给承兑商（买家）- 合约退回USDT
 * 2. 释放USDT给卖家（包含其他分润方）- 合约释放USDT并分润
 */
class ArbitrationControllerV2 extends ApiController
{
    protected $contractService;
    protected $memberAccountService;
    protected $memberOrderService;

    public function __construct(
        ContractService $contractService,
        BMemberAccountService $memberAccountService,
        \App\Services\BMemberOrderService $memberOrderService
    ) {
        $this->contractService = $contractService;
        $this->memberAccountService = $memberAccountService;
        $this->memberOrderService = $memberOrderService;
    }

    /**
     * 获取仲裁列表
     */
    public function list(Request $request)
    {
        $status = $request->input('status'); // pending/processing/completed
        $orderNo = $request->input('order_no');
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        $query = EscrowOrder::where('arbitration_status', '!=', null)
            ->with(['buyer', 'seller', 'merchant', 'bMemberAccount']);

        if ($status) {
            $query->where('arbitration_status', $status);
        }

        if ($orderNo) {
            $query->where('order_no', 'like', "%{$orderNo}%");
        }

        $total = $query->count();
        $orders = $query->orderBy('arbitration_at', 'desc')
            ->skip(($page - 1) * $pageSize)
            ->take($pageSize)
            ->get();

        return $this->successWithData([
            'list' => $orders,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 获取仲裁详情
     */
    public function detail($id)
    {
        $order = EscrowOrder::with([
            'buyer',
            'seller',
            'merchant',
            'bMemberAccount',
            'chatMessages' => function($q) {
                $q->orderBy('created_at', 'asc');
            },
            'proofs'
        ])->find($id);

        if (!$order) {
            return $this->error('订单不存在');
        }

        if (!$order->arbitration_status) {
            return $this->error('该订单未进入仲裁');
        }

        return $this->successWithData($order);
    }

    /**
     * 问题1：执行裁决（只有两种结果）
     * 
     * 1. refund - 退给承兑商（买家）
     *    - 合约退回USDT给买家
     *    - 如果是B端会员卖单，解冻会员USDT
     * 
     * 2. release - 释放USDT给卖家（包含其他分润方）
     *    - 合约释放USDT给卖家
     *    - 如果有分润配置，自动分润给推荐人和总代理
     *    - 如果是B端会员卖单，扣除会员冻结USDT
     *    - 如果是B端会员买单，增加会员USDT余额
     */
    public function execute(Request $request, $id)
    {
        if ($vr = $this->verifyField($request->all(), [
            'action' => 'required|in:refund,release', // 只有两种结果
            'remark' => 'required|string|max:500',
        ])) return $vr;

        $action = $request->input('action');
        $remark = $request->input('remark');

        try {
            return DB::transaction(function () use ($id, $action, $remark) {
                $order = EscrowOrder::lockForUpdate()->find($id);

                if (!$order) {
                    throw new \Exception('订单不存在');
                }

                if (!$order->arbitration_status) {
                    throw new \Exception('该订单未进入仲裁');
                }

                if ($order->arbitration_status === 'completed') {
                    throw new \Exception('该仲裁已完成');
                }

                // 执行裁决
                if ($action === 'refund') {
                    // 结果1：退给承兑商（买家）
                    $this->executeRefund($order, $remark);
                } else {
                    // 结果2：释放USDT给卖家（包含分润）
                    $this->executeRelease($order, $remark);
                }

                // 更新仲裁状态
                $order->arbitration_status = 'completed';
                $order->arbitration_result = $action;
                $order->arbitration_remark = $remark;
                $order->arbitration_completed_at = now();
                $order->status = $action === 'refund' ? 'refunded' : 'completed';
                $order->save();

                return $this->successWithData([
                    'order_no' => $order->order_no,
                    'action' => $action,
                    'status' => $order->status,
                ], '裁决执行成功');
            });
        } catch (\Exception $e) {
            Log::error('执行仲裁失败', [
                'order_id' => $id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 执行退款（退给承兑商/买家）
     */
    private function executeRefund(EscrowOrder $order, string $remark)
    {
        Log::info('执行仲裁：退给承兑商', [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'type' => $order->type,
        ]);

        // 调用智能合约退回USDT
        try {
            $txHash = $this->contractService->refundOrder($order->id);
            $order->refund_tx_hash = $txHash;
            $order->save();
        } catch (\Exception $e) {
            Log::error('智能合约退款失败', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('智能合约退款失败：' . $e->getMessage());
        }

        // 如果是B端会员卖单，解冻会员USDT
        if ($order->type === 'sell' && $order->b_member_account_id) {
            $this->memberAccountService->cancelSellOrder(
                $order->b_member_account_id,
                $order->amount,
                $order->id
            );
        }

        Log::info('仲裁退款完成', [
            'order_id' => $order->id,
            'tx_hash' => $txHash,
        ]);
    }

    /**
     * 执行释放（释放USDT给卖家，包含分润）
     */
    private function executeRelease(EscrowOrder $order, string $remark)
    {
        Log::info('执行仲裁：释放USDT给卖家', [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'type' => $order->type,
        ]);

        // 调用智能合约释放USDT（包含分润）
        try {
            // 问题4：B端会员没有分润和上级代理；但是承兑商有直推奖励和总代理
            $profitShareConfig = $this->getProfitShareConfig($order);
            
            $txHash = $this->contractService->releaseOrderWithProfitShare(
                $order->id,
                $profitShareConfig
            );
            
            $order->release_tx_hash = $txHash;
            $order->save();
        } catch (\Exception $e) {
            Log::error('智能合约释放失败', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            throw new \Exception('智能合约释放失败：' . $e->getMessage());
        }

        // 如果是B端会员卖单，扣除会员冻结USDT
        if ($order->type === 'sell' && $order->b_member_account_id) {
            $this->memberAccountService->completeSellOrder(
                $order->b_member_account_id,
                $order->amount,
                $order->total_price,
                $order->id
            );
        }

        // 如果是B端会员买单，增加会员USDT余额
        if ($order->type === 'buy' && $order->b_member_account_id) {
            $this->memberAccountService->buyUsdt(
                $order->b_member_account_id,
                $order->amount,
                $order->id
            );
        }

        Log::info('仲裁释放完成', [
            'order_id' => $order->id,
            'tx_hash' => $txHash,
        ]);
    }

    /**
     * 问题4：获取分润配置
     * 
     * B端会员没有分润和上级代理
     * 承兑商有直推奖励和总代理
     */
    private function getProfitShareConfig(EscrowOrder $order): array
    {
        $config = [
            'main_recipient' => null, // 主要接收人
            'profit_shares' => [], // 分润配置
        ];

        // 确定主要接收人
        if ($order->type === 'sell') {
            // 卖单：承兑商是买家，主要接收人是承兑商
            $config['main_recipient'] = [
                'address' => $order->merchant->wallet_address,
                'amount' => $order->amount,
            ];

            // 承兑商有推荐人，给推荐人分润
            if ($order->merchant->referrer_id) {
                $referrer = \App\Models\OtcMerchant::find($order->merchant->referrer_id);
                if ($referrer && $referrer->wallet_address) {
                    $referralRate = env('MERCHANT_REFERRAL_RATE', 0.001); // 0.1%
                    $referralAmount = bcmul($order->amount, (string)$referralRate, 6);
                    
                    $config['profit_shares'][] = [
                        'address' => $referrer->wallet_address,
                        'amount' => $referralAmount,
                        'type' => 'referral', // 直推奖励
                    ];
                }
            }

            // 承兑商有总代理，给总代理分润
            if ($order->merchant->agent_id) {
                $agent = \App\Models\OtcMerchant::find($order->merchant->agent_id);
                if ($agent && $agent->wallet_address) {
                    $agentRate = env('MERCHANT_AGENT_RATE', 0.0005); // 0.05%
                    $agentAmount = bcmul($order->amount, (string)$agentRate, 6);
                    
                    $config['profit_shares'][] = [
                        'address' => $agent->wallet_address,
                        'amount' => $agentAmount,
                        'type' => 'agent', // 总代理
                    ];
                }
            }
        } else {
            // 买单：承兑商是卖家，主要接收人是B端平台钱包
            $config['main_recipient'] = [
                'address' => env('B_PLATFORM_WALLET_ADDRESS'),
                'amount' => $order->amount,
            ];

            // B端会员没有分润和上级代理（问题4）
            // 所以这里不添加任何分润配置
        }

        return $config;
    }

    /**
     * 获取仲裁统计
     */
    public function stats()
    {
        $pending = EscrowOrder::where('arbitration_status', 'pending')->count();
        $processing = EscrowOrder::where('arbitration_status', 'processing')->count();
        $completed = EscrowOrder::where('arbitration_status', 'completed')->count();

        $refunded = EscrowOrder::where('arbitration_result', 'refund')->count();
        $released = EscrowOrder::where('arbitration_result', 'release')->count();

        return $this->successWithData([
            'pending' => $pending,
            'processing' => $processing,
            'completed' => $completed,
            'refunded' => $refunded,
            'released' => $released,
        ]);
    }
}
