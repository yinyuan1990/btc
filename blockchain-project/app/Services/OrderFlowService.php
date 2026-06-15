<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderProof;
use App\Models\AdminLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 订单流程服务
 * 完整的去中心化托管交易流程
 */
class OrderFlowService
{
    private ContractService $contractService;

    public function __construct(ContractService $contractService)
    {
        $this->contractService = $contractService;
    }

    /**
     * 步骤1: 创建订单并锁定USDT到合约
     * 
     * @param int $orderId 订单ID（已通过撮合引擎匹配）
     * @return array
     */
    public function lockUSDTToContract(int $orderId): array
    {
        try {
            DB::beginTransaction();

            $order = Order::find($orderId);
            if (!$order) {
                return ['success' => false, 'error' => '订单不存在'];
            }

            if ($order->status !== 'matched') {
                return ['success' => false, 'error' => '订单状态不正确'];
            }

            // 调用智能合约锁定USDT
            $contractResult = $this->contractService->lockUSDT(
                $order->id,
                $order->user_id,
                $order->merchant_id,
                $order->amount
            );

            if (!$contractResult['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => '锁定USDT到合约失败: ' . $contractResult['error']
                ];
            }

            // 更新订单状态
            $order->update([
                'status' => 'locked',
                'contract_tx_hash' => $contractResult['tx_hash'],
                'locked_at' => now(),
            ]);

            DB::commit();

            Log::info('USDT已锁定到合约', [
                'order_id' => $orderId,
                'amount' => $order->amount,
                'tx_hash' => $contractResult['tx_hash']
            ]);

            return [
                'success' => true,
                'data' => [
                    'order_id' => $orderId,
                    'tx_hash' => $contractResult['tx_hash'],
                    'status' => 'locked'
                ]
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('锁定USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 步骤2: 用户上传付款凭证
     * 
     * @param int $orderId 订单ID
     * @param int $userId 用户ID
     * @param string $proofImage 凭证图片URL
     * @param string $remark 备注
     * @return array
     */
    public function uploadPaymentProof(
        int $orderId,
        int $userId,
        string $proofImage,
        string $remark = ''
    ): array {
        try {
            DB::beginTransaction();

            $order = Order::find($orderId);
            if (!$order) {
                return ['success' => false, 'error' => '订单不存在'];
            }

            if ($order->user_id !== $userId) {
                return ['success' => false, 'error' => '无权操作此订单'];
            }

            if ($order->status !== 'locked') {
                return ['success' => false, 'error' => '订单状态不正确'];
            }

            // 创建付款凭证记录
            $proof = OrderProof::create([
                'order_id' => $orderId,
                'user_id' => $userId,
                'type' => 'payment',
                'image_url' => $proofImage,
                'remark' => $remark,
                'status' => 'pending',
            ]);

            // 更新订单状态
            $order->update([
                'status' => 'payment_uploaded',
                'payment_proof_id' => $proof->id,
                'payment_uploaded_at' => now(),
            ]);

            DB::commit();

            Log::info('用户上传付款凭证', [
                'order_id' => $orderId,
                'user_id' => $userId,
                'proof_id' => $proof->id
            ]);

            return [
                'success' => true,
                'data' => [
                    'order_id' => $orderId,
                    'proof_id' => $proof->id,
                    'status' => 'payment_uploaded'
                ]
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('上传付款凭证失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 步骤3: 承兑商上传收款凭证
     * 
     * @param int $orderId 订单ID
     * @param int $merchantId 承兑商ID
     * @param string $proofImage 凭证图片URL
     * @param string $remark 备注
     * @return array
     */
    public function uploadReceiptProof(
        int $orderId,
        int $merchantId,
        string $proofImage,
        string $remark = ''
    ): array {
        try {
            DB::beginTransaction();

            $order = Order::find($orderId);
            if (!$order) {
                return ['success' => false, 'error' => '订单不存在'];
            }

            if ($order->merchant_id !== $merchantId) {
                return ['success' => false, 'error' => '无权操作此订单'];
            }

            if ($order->status !== 'payment_uploaded') {
                return ['success' => false, 'error' => '订单状态不正确，请等待用户上传付款凭证'];
            }

            // 创建收款凭证记录
            $proof = OrderProof::create([
                'order_id' => $orderId,
                'user_id' => $merchantId,
                'type' => 'receipt',
                'image_url' => $proofImage,
                'remark' => $remark,
                'status' => 'pending',
            ]);

            // 更新订单状态
            $order->update([
                'status' => 'receipt_uploaded',
                'receipt_proof_id' => $proof->id,
                'receipt_uploaded_at' => now(),
            ]);

            DB::commit();

            Log::info('承兑商上传收款凭证', [
                'order_id' => $orderId,
                'merchant_id' => $merchantId,
                'proof_id' => $proof->id
            ]);

            return [
                'success' => true,
                'data' => [
                    'order_id' => $orderId,
                    'proof_id' => $proof->id,
                    'status' => 'receipt_uploaded'
                ]
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('上传收款凭证失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 步骤4: 客服审核凭证
     * 
     * @param int $orderId 订单ID
     * @param int $adminId 客服ID
     * @param bool $approved 是否通过
     * @param string $reason 审核原因
     * @return array
     */
    public function reviewProofs(
        int $orderId,
        int $adminId,
        bool $approved,
        string $reason = ''
    ): array {
        try {
            DB::beginTransaction();

            $order = Order::find($orderId);
            if (!$order) {
                return ['success' => false, 'error' => '订单不存在'];
            }

            if ($order->status !== 'receipt_uploaded') {
                return ['success' => false, 'error' => '订单状态不正确'];
            }

            if ($approved) {
                // 审核通过 -> 触发合约放币
                $releaseResult = $this->releaseUSDTFromContract($orderId, $adminId);

                if (!$releaseResult['success']) {
                    DB::rollBack();
                    return [
                        'success' => false,
                        'error' => '触发合约放币失败: ' . $releaseResult['error']
                    ];
                }

                // 更新凭证状态
                OrderProof::where('order_id', $orderId)
                    ->update(['status' => 'approved']);

                // 更新订单状态
                $order->update([
                    'status' => 'completed',
                    'reviewed_by' => $adminId,
                    'reviewed_at' => now(),
                    'review_result' => 'approved',
                    'review_reason' => $reason,
                    'completed_at' => now(),
                ]);

                // 记录操作日志
                AdminLog::create([
                    'admin_id' => $adminId,
                    'action' => 'approve_order',
                    'target_type' => 'Order',
                    'target_id' => $orderId,
                    'description' => "审核通过订单 #{$orderId}",
                    'ip' => request()->ip(),
                ]);

                DB::commit();

                Log::info('订单审核通过，已放币', [
                    'order_id' => $orderId,
                    'admin_id' => $adminId,
                    'tx_hash' => $releaseResult['tx_hash']
                ]);

                return [
                    'success' => true,
                    'data' => [
                        'order_id' => $orderId,
                        'status' => 'completed',
                        'tx_hash' => $releaseResult['tx_hash']
                    ]
                ];
            } else {
                // 审核拒绝 -> 退回USDT给承兑商
                $refundResult = $this->refundUSDTToMerchant($orderId, $adminId, $reason);

                if (!$refundResult['success']) {
                    DB::rollBack();
                    return [
                        'success' => false,
                        'error' => '退回USDT失败: ' . $refundResult['error']
                    ];
                }

                // 更新凭证状态
                OrderProof::where('order_id', $orderId)
                    ->update(['status' => 'rejected']);

                // 更新订单状态
                $order->update([
                    'status' => 'rejected',
                    'reviewed_by' => $adminId,
                    'reviewed_at' => now(),
                    'review_result' => 'rejected',
                    'review_reason' => $reason,
                ]);

                // 记录操作日志
                AdminLog::create([
                    'admin_id' => $adminId,
                    'action' => 'reject_order',
                    'target_type' => 'Order',
                    'target_id' => $orderId,
                    'description' => "审核拒绝订单 #{$orderId}，原因: {$reason}",
                    'ip' => request()->ip(),
                ]);

                DB::commit();

                Log::info('订单审核拒绝，已退回USDT', [
                    'order_id' => $orderId,
                    'admin_id' => $adminId,
                    'reason' => $reason,
                    'tx_hash' => $refundResult['tx_hash']
                ]);

                return [
                    'success' => true,
                    'data' => [
                        'order_id' => $orderId,
                        'status' => 'rejected',
                        'tx_hash' => $refundResult['tx_hash']
                    ]
                ];
            }
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('审核凭证失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 步骤5: 触发合约放币（审核通过）
     */
    private function releaseUSDTFromContract(int $orderId, int $adminId): array
    {
        $order = Order::find($orderId);
        if (!$order) {
            return ['success' => false, 'error' => '订单不存在'];
        }

        // 调用智能合约释放USDT给用户
        $result = $this->contractService->releaseUSDT(
            $order->id,
            $order->user_id,
            $order->amount
        );

        if ($result['success']) {
            $order->update([
                'release_tx_hash' => $result['tx_hash'],
                'released_at' => now(),
            ]);
        }

        return $result;
    }

    /**
     * 退回USDT给承兑商（审核拒绝）
     */
    private function refundUSDTToMerchant(int $orderId, int $adminId, string $reason): array
    {
        $order = Order::find($orderId);
        if (!$order) {
            return ['success' => false, 'error' => '订单不存在'];
        }

        // 调用智能合约退回USDT给承兑商
        $result = $this->contractService->refundUSDT(
            $order->id,
            $order->merchant_id,
            $order->amount,
            $reason
        );

        if ($result['success']) {
            $order->update([
                'refund_tx_hash' => $result['tx_hash'],
                'refunded_at' => now(),
            ]);
        }

        return $result;
    }

    /**
     * 仲裁处理（纠纷订单）
     * 
     * @param int $orderId 订单ID
     * @param int $adminId 管理员ID
     * @param string $decision 仲裁决定 release_to_user|refund_to_merchant
     * @param string $reason 仲裁原因
     * @return array
     */
    public function arbitrate(
        int $orderId,
        int $adminId,
        string $decision,
        string $reason
    ): array {
        try {
            DB::beginTransaction();

            $order = Order::find($orderId);
            if (!$order) {
                return ['success' => false, 'error' => '订单不存在'];
            }

            if (!in_array($order->status, ['disputed', 'receipt_uploaded'])) {
                return ['success' => false, 'error' => '订单状态不支持仲裁'];
            }

            if ($decision === 'release_to_user') {
                // 仲裁决定：放币给用户
                $result = $this->releaseUSDTFromContract($orderId, $adminId);
                $finalStatus = 'completed';
            } else {
                // 仲裁决定：退回给承兑商
                $result = $this->refundUSDTToMerchant($orderId, $adminId, $reason);
                $finalStatus = 'refunded';
            }

            if (!$result['success']) {
                DB::rollBack();
                return [
                    'success' => false,
                    'error' => '仲裁执行失败: ' . $result['error']
                ];
            }

            // 更新订单状态
            $order->update([
                'status' => $finalStatus,
                'arbitrated_by' => $adminId,
                'arbitrated_at' => now(),
                'arbitration_decision' => $decision,
                'arbitration_reason' => $reason,
            ]);

            // 记录操作日志
            AdminLog::create([
                'admin_id' => $adminId,
                'action' => 'arbitrate_order',
                'target_type' => 'Order',
                'target_id' => $orderId,
                'description' => "仲裁订单 #{$orderId}，决定: {$decision}，原因: {$reason}",
                'ip' => request()->ip(),
            ]);

            DB::commit();

            Log::info('订单仲裁完成', [
                'order_id' => $orderId,
                'admin_id' => $adminId,
                'decision' => $decision,
                'tx_hash' => $result['tx_hash']
            ]);

            return [
                'success' => true,
                'data' => [
                    'order_id' => $orderId,
                    'status' => $finalStatus,
                    'decision' => $decision,
                    'tx_hash' => $result['tx_hash']
                ]
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('仲裁订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 获取订单完整流程信息
     */
    public function getOrderFlow(int $orderId): array
    {
        $order = Order::with([
            'user',
            'merchant',
            'paymentProof',
            'receiptProof',
            'reviewer',
            'arbitrator'
        ])->find($orderId);

        if (!$order) {
            return ['success' => false, 'error' => '订单不存在'];
        }

        return [
            'success' => true,
            'data' => [
                'order_id' => $order->id,
                'status' => $order->status,
                'amount' => $order->amount,
                'price' => $order->price,
                
                // 时间线
                'timeline' => [
                    'created_at' => $order->created_at,
                    'matched_at' => $order->matched_at,
                    'locked_at' => $order->locked_at,
                    'payment_uploaded_at' => $order->payment_uploaded_at,
                    'receipt_uploaded_at' => $order->receipt_uploaded_at,
                    'reviewed_at' => $order->reviewed_at,
                    'completed_at' => $order->completed_at,
                ],
                
                // 链上记录
                'blockchain' => [
                    'lock_tx_hash' => $order->contract_tx_hash,
                    'release_tx_hash' => $order->release_tx_hash,
                    'refund_tx_hash' => $order->refund_tx_hash,
                ],
                
                // 凭证
                'proofs' => [
                    'payment' => $order->paymentProof,
                    'receipt' => $order->receiptProof,
                ],
                
                // 审核信息
                'review' => [
                    'result' => $order->review_result,
                    'reason' => $order->review_reason,
                    'reviewer' => $order->reviewer,
                ],
            ]
        ];
    }
}
