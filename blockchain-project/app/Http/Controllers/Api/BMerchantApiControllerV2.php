<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiController;
use App\Models\BMerchant;
use App\Models\BMerchantOrderMapping;
use App\Models\BMemberAccount;
use App\Models\EscrowOrder;
use App\Models\ExchangeRate;
use App\Models\RateConfig;
use App\Services\BMemberAccountService;
use App\Services\Blockchain\ContractService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * B端API控制器 V2
 * 集成会员账户系统和智能合约
 */
class BMerchantApiControllerV2 extends ApiController
{
    protected $memberAccountService;
    protected $contractService;

    public function __construct(
        BMemberAccountService $memberAccountService,
        ContractService $contractService
    ) {
        $this->memberAccountService = $memberAccountService;
        $this->contractService = $contractService;
    }

    /**
     * 获取实时汇率
     */
    public function getRate(Request $request)
    {
        $merchant = $request->input('b_merchant');

        try {
            // 获取最新汇率
            $rate = ExchangeRate::where('from_currency', 'CNY')
                ->where('to_currency', 'USDT')
                ->latest()
                ->first();

            if (!$rate) {
                return $this->error('汇率数据不存在');
            }

            // 获取商户费率配置（使用B端平台的费率）
            $feeRate = $merchant->buy_fee_rate ?? 0.02; // 默认2%
            $rateMarkup = $rateConfig ? $rateConfig->rate_markup : 0.05; // 默认上浮0.05

            // 计算买入和卖出汇率
            $baseRate = $rate->rate;
            $buyRate = $baseRate * (1 + $rateMarkup); // 买入汇率（上浮）
            $sellRate = $baseRate * (1 - $rateMarkup); // 卖出汇率（下浮）

            return $this->successWithData([
                'rate' => round($baseRate, 4),
                'buy_rate' => round($buyRate, 4),
                'sell_rate' => round($sellRate, 4),
                'fee_rate' => $feeRate,
                'updated_at' => $rate->updated_at->toDateTimeString(),
            ]);
        } catch (\Exception $e) {
            Log::error('B端API获取汇率失败', [
                'merchant_id' => $merchant->id,
                'error' => $e->getMessage(),
            ]);
            return $this->error('获取汇率失败');
        }
    }

    /**
     * 创建卖单（会员卖USDT）
     * 
     * 流程：
     * 1. 获取或创建会员账户
     * 2. 检查会员USDT余额
     * 3. 冻结会员USDT
     * 4. 匹配承兑商
     * 5. 调用智能合约锁定平台钱包USDT
     * 6. 创建订单
     */
    public function createSellOrder(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
            'user_name' => 'required|string|max:100',
            'amount' => 'required|numeric|min:10',
            'notify_url' => 'nullable|url',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');
        $userName = $request->input('user_name');
        $amount = $request->input('amount');
        $notifyUrl = $request->input('notify_url');

        try {
            return DB::transaction(function () use ($merchant, $userId, $userName, $amount, $notifyUrl) {
                // 1. 获取或创建会员账户
                $memberAccount = $this->memberAccountService->getOrCreateAccount(
                    $merchant->id,
                    $userId,
                    $userName
                );

                // 2. 检查会员USDT余额
                if (!$memberAccount->hasEnoughUsdt($amount)) {
                    throw new \Exception('USDT余额不足，当前余额：' . $memberAccount->usdt_balance);
                }

                // 获取汇率
                $rate = ExchangeRate::where('from_currency', 'CNY')
                    ->where('to_currency', 'USDT')
                    ->latest()
                    ->first();

                if (!$rate) {
                    throw new \Exception('汇率数据不存在');
                }

                // 获取费率配置（使用B端平台的费率）
                $feeRate = $merchant->sell_fee_rate ?? 0.02;
                
                // 计算金额
                $sellRate = $rate->rate;
                $cnyAmount = bcmul($amount, (string)$sellRate, 2);
                $fee = bcmul($cnyAmount, (string)$feeRate, 2);
                $actualCnyAmount = bcsub($cnyAmount, $fee, 2);

                // 匹配承兑商
                $otcMerchant = \App\Models\OtcMerchant::where('status', 'active')
                    ->where('balance', '>=', $cnyAmount)
                    ->where('global_switch', true)
                    ->first();

                if (!$otcMerchant) {
                    throw new \Exception('暂无可用承兑商');
                }

                // 生成订单号
                $orderNo = 'SELL' . date('YmdHis') . rand(1000, 9999);

                // 创建订单
                $order = EscrowOrder::create([
                    'order_no' => $orderNo,
                    'type' => 'sell',
                    'buyer_id' => $otcMerchant->user_id,
                    'seller_id' => null, // B端会员没有系统账户
                    'merchant_id' => $otcMerchant->id,
                    'b_merchant_id' => $merchant->id,
                    'b_member_account_id' => $memberAccount->id,
                    'amount' => $amount,
                    'price' => $sellRate,
                    'total_price' => $cnyAmount,
                    'fee' => $fee,
                    'status' => 'pending',
                    'expires_at' => now()->addMinutes(30),
                ]);

                // 3. 冻结会员USDT
                $this->memberAccountService->sellUsdt($memberAccount->id, $amount, $order->id);

                // 4. 调用智能合约锁定平台钱包USDT
                try {
                    $txHash = $this->contractService->lockUSDT(
                        $order->id,
                        $otcMerchant->wallet_address ?? env('PLATFORM_WALLET_ADDRESS'),
                        $amount,
                        2 // 卖单
                    );

                    $order->tx_hash = $txHash;
                    $order->save();
                } catch (\Exception $e) {
                    // 合约调用失败，回滚会员余额
                    $this->memberAccountService->cancelSellOrder($memberAccount->id, $amount, $order->id);
                    
                    Log::error('智能合约锁定USDT失败', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);

                    throw new \Exception('智能合约调用失败，请稍后重试');
                }

                // 创建订单映射
                BMerchantOrderMapping::create([
                    'merchant_id' => $merchant->id,
                    'merchant_user_id' => $userId,
                    'merchant_user_name' => $userName,
                    'order_id' => $order->id,
                    'order_no' => $orderNo,
                ]);

                // 获取承兑商收款方式（平台银行账户）
                $platformPayment = [
                    'type' => 'bank',
                    'bank_name' => env('PLATFORM_BANK_NAME', '中国银行'),
                    'account_name' => env('PLATFORM_BANK_ACCOUNT_NAME', 'XX平台'),
                    'account_number' => $this->maskAccountNumber(env('PLATFORM_BANK_ACCOUNT', '6222...')),
                ];

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'amount' => $amount,
                    'cny_amount' => round($cnyAmount, 2),
                    'actual_cny_amount' => round($actualCnyAmount, 2),
                    'rate' => round($sellRate, 4),
                    'fee' => round($fee, 6),
                    'platform_payment' => $platformPayment,
                    'merchant' => [
                        'name' => $otcMerchant->name ?? '承兑商',
                    ],
                    'expire_at' => $order->expires_at->toDateTimeString(),
                    'status' => 'pending',
                    'tx_hash' => $order->tx_hash,
                    'tips' => '请承兑商转账CNY到平台银行账户，并上传转账凭证',
                ], '订单创建成功');
            });
        } catch (\Exception $e) {
            Log::error('B端API创建卖单失败', [
                'merchant_id' => $merchant->id,
                'user_id' => $userId,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 创建买单（会员买USDT）
     * 
     * 流程：
     * 1. 获取或创建会员账户
     * 2. 检查会员CNY余额（如果已充值）
     * 3. 匹配承兑商
     * 4. 调用智能合约锁定承兑商USDT
     * 5. 创建订单
     */
    public function createBuyOrder(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
            'user_name' => 'required|string|max:100',
            'amount' => 'required|numeric|min:10',
            'notify_url' => 'nullable|url',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');
        $userName = $request->input('user_name');
        $amount = $request->input('amount');
        $notifyUrl = $request->input('notify_url');

        try {
            return DB::transaction(function () use ($merchant, $userId, $userName, $amount, $notifyUrl) {
                // 1. 获取或创建会员账户
                $memberAccount = $this->memberAccountService->getOrCreateAccount(
                    $merchant->id,
                    $userId,
                    $userName
                );

                // 获取汇率
                $rate = ExchangeRate::where('from_currency', 'CNY')
                    ->where('to_currency', 'USDT')
                    ->latest()
                    ->first();

                if (!$rate) {
                    throw new \Exception('汇率数据不存在');
                }

                // 获取费率配置（使用B端平台的费率）
                $feeRate = $merchant->buy_fee_rate ?? 0.02;
                
                // 计算金额
                $buyRate = $rate->rate;
                $cnyAmount = bcmul($amount, (string)$buyRate, 2);
                $fee = bcmul($cnyAmount, (string)$feeRate, 2);
                $actualAmount = $amount; // 买单实际USDT数量不变，只收手续费

                // 匹配承兑商
                $otcMerchant = \App\Models\OtcMerchant::where('status', 'active')
                    ->where('balance', '>=', $amount)
                    ->where('global_switch', true)
                    ->first();

                if (!$otcMerchant) {
                    throw new \Exception('暂无可用承兑商');
                }

                // 生成订单号
                $orderNo = 'BUY' . date('YmdHis') . rand(1000, 9999);

                // 创建订单
                $order = EscrowOrder::create([
                    'order_no' => $orderNo,
                    'type' => 'buy',
                    'buyer_id' => null, // B端会员没有系统账户
                    'seller_id' => $otcMerchant->user_id,
                    'merchant_id' => $otcMerchant->id,
                    'b_merchant_id' => $merchant->id,
                    'b_member_account_id' => $memberAccount->id,
                    'amount' => $amount,
                    'price' => $buyRate,
                    'total_price' => $cnyAmount,
                    'fee' => $fee,
                    'status' => 'pending',
                    'payment_method' => 'bank',
                    'expires_at' => now()->addMinutes(30),
                ]);

                // 调用智能合约锁定承兑商USDT
                try {
                    $txHash = $this->contractService->lockUSDT(
                        $order->id,
                        $otcMerchant->wallet_address ?? env('PLATFORM_WALLET_ADDRESS'),
                        $amount,
                        1 // 买单
                    );

                    $order->tx_hash = $txHash;
                    $order->save();
                } catch (\Exception $e) {
                    Log::error('智能合约锁定USDT失败', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);

                    throw new \Exception('智能合约调用失败，请稍后重试');
                }

                // 创建订单映射
                BMerchantOrderMapping::create([
                    'merchant_id' => $merchant->id,
                    'merchant_user_id' => $userId,
                    'merchant_user_name' => $userName,
                    'order_id' => $order->id,
                    'order_no' => $orderNo,
                ]);

                // 平台收款方式
                $platformPayment = [
                    'type' => 'bank',
                    'bank_name' => env('PLATFORM_BANK_NAME', '中国银行'),
                    'account_name' => env('PLATFORM_BANK_ACCOUNT_NAME', 'XX平台'),
                    'account_number' => $this->maskAccountNumber(env('PLATFORM_BANK_ACCOUNT', '6222...')),
                ];

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'amount' => $amount,
                    'actual_amount' => round($actualAmount, 6),
                    'cny_amount' => round($cnyAmount, 2),
                    'rate' => round($buyRate, 4),
                    'fee' => round($fee, 6),
                    'platform_payment' => $platformPayment,
                    'expire_at' => $order->expires_at->toDateTimeString(),
                    'status' => 'pending',
                    'tx_hash' => $order->tx_hash,
                    'tips' => '请会员转账CNY到平台银行账户，并上传转账凭证',
                ], '订单创建成功');
            });
        } catch (\Exception $e) {
            Log::error('B端API创建买单失败', [
                'merchant_id' => $merchant->id,
                'user_id' => $userId,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 确认收款（客服审核通过后调用）
     * 
     * 卖单流程：
     * 1. 调用智能合约释放USDT给承兑商
     * 2. 扣除会员冻结的USDT
     * 3. 增加会员CNY余额
     * 
     * 买单流程：
     * 1. 调用智能合约释放USDT到平台钱包
     * 2. 增加会员USDT余额
     */
    public function confirmReceipt(Request $request, $orderNo)
    {
        $merchant = $request->input('b_merchant');

        try {
            return DB::transaction(function () use ($merchant, $orderNo) {
                // 查找订单映射
                $mapping = BMerchantOrderMapping::where('merchant_id', $merchant->id)
                    ->where('order_no', $orderNo)
                    ->first();

                if (!$mapping) {
                    throw new \Exception('订单不存在');
                }

                // 查找订单
                $order = EscrowOrder::lockForUpdate()->find($mapping->order_id);
                if (!$order) {
                    throw new \Exception('订单不存在');
                }

                // 验证订单状态
                if ($order->status !== 'paid') {
                    throw new \Exception('订单状态不正确，当前状态：' . $order->status);
                }

                // 调用资金分配服务，分配USDT（链上转账）
                try {
                    $distributionService = app(\App\Services\Escrow\FundDistributionService::class);
                    $result = $distributionService->distributeFunds($order);
                    $order->tx_hash = $result['tx_hash'];
                } catch (\Exception $e) {
                    Log::error('资金分配失败', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);

                    throw new \Exception('资金分配失败，请稍后重试：' . $e->getMessage());
                }

                // 根据订单类型处理会员账户余额（B端平台内部账户）
                // 注意：链上USDT分配和账户余额更新是分开的
                // - 链上USDT分配：通过智能合约转账到BSC钱包地址
                // - 账户余额更新：更新B端平台内部的账户余额记录
                if ($order->type === 'sell') {
                    // 卖单：扣除会员冻结USDT，增加CNY余额
                    $this->memberAccountService->completeSellOrder(
                        $order->b_member_account_id,
                        $order->amount,
                        $order->total_price,
                        $order->id
                    );
                } else {
                    // 买单：增加会员USDT余额
                    $this->memberAccountService->buyUsdt(
                        $order->b_member_account_id,
                        $order->amount,
                        $order->id
                    );
                }

                // 更新订单状态
                $order->status = 'completed';
                $order->completed_at = now();
                $order->save();

                // 发送回调通知
                $this->sendCallback($merchant, $order, $mapping);

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'status' => 'completed',
                    'tx_hash' => $order->tx_hash,
                ], '订单已完成');
            });
        } catch (\Exception $e) {
            Log::error('B端API确认收款失败', [
                'merchant_id' => $merchant->id,
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 确认付款（买家点击"我已付款"）
     */
    public function confirmPayment(Request $request, $orderNo)
    {
        $merchant = $request->input('b_merchant');

        try {
            return DB::transaction(function () use ($merchant, $orderNo) {
                // 查找订单映射
                $mapping = BMerchantOrderMapping::where('merchant_id', $merchant->id)
                    ->where('order_no', $orderNo)
                    ->first();

                if (!$mapping) {
                    throw new \Exception('订单不存在');
                }

                // 查找订单
                $order = EscrowOrder::lockForUpdate()->find($mapping->order_id);
                if (!$order) {
                    throw new \Exception('订单不存在');
                }

                // 验证订单状态
                if ($order->status !== 'pending') {
                    throw new \Exception('订单状态不正确，当前状态：' . $order->status);
                }

                // 验证订单类型（只有买单需要确认付款）
                if ($order->type !== 'buy') {
                    throw new \Exception('只有买单可以确认付款');
                }

                // 更新订单状态
                $order->status = 'paid';
                $order->paid_at = now();
                $order->save();

                // 发送通知给承兑商（通过聊天系统）
                if ($order->merchant_id) {
                    $chatService = app(\App\Services\Escrow\ChatService::class);
                    $chatService->sendSystemMessage(
                        $order->id,
                        '买家已确认付款，请及时确认收款'
                    );
                }

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'status' => 'paid',
                ], '已通知承兑商确认收款');
            });
        } catch (\Exception $e) {
            Log::error('B端API确认付款失败', [
                'merchant_id' => $merchant->id,
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 取消订单
     */
    public function cancelOrder(Request $request, $orderNo)
    {
        if ($vr = $this->verifyField($request->all(), [
            'reason' => 'nullable|string|max:500',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $reason = $request->input('reason', '用户取消');

        try {
            return DB::transaction(function () use ($merchant, $orderNo, $reason) {
                // 查找订单映射
                $mapping = BMerchantOrderMapping::where('merchant_id', $merchant->id)
                    ->where('order_no', $orderNo)
                    ->first();

                if (!$mapping) {
                    throw new \Exception('订单不存在');
                }

                // 查找订单
                $order = EscrowOrder::lockForUpdate()->find($mapping->order_id);
                if (!$order) {
                    throw new \Exception('订单不存在');
                }

                // 验证订单状态
                if (!in_array($order->status, ['pending', 'paid'])) {
                    throw new \Exception('订单状态不允许取消');
                }

                // 调用智能合约退回USDT
                try {
                    $txHash = $this->contractService->cancelOrder($order->id);
                    $order->tx_hash = $txHash;
                } catch (\Exception $e) {
                    Log::error('智能合约取消订单失败', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);

                    throw new \Exception('智能合约调用失败，请稍后重试');
                }

                // 如果是卖单，解冻会员USDT
                if ($order->type === 'sell') {
                    $this->memberAccountService->cancelSellOrder(
                        $order->b_member_account_id,
                        $order->amount,
                        $order->id
                    );
                }

                // 更新订单状态
                $order->status = 'cancelled';
                $order->cancel_reason = $reason;
                $order->cancelled_at = now();
                $order->save();

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'status' => 'cancelled',
                ], '订单已取消');
            });
        } catch (\Exception $e) {
            Log::error('B端API取消订单失败', [
                'merchant_id' => $merchant->id,
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 查询订单状态
     */
    public function getOrder(Request $request, $orderNo)
    {
        $merchant = $request->input('b_merchant');

        try {
            // 查找订单映射
            $mapping = BMerchantOrderMapping::where('merchant_id', $merchant->id)
                ->where('order_no', $orderNo)
                ->first();

            if (!$mapping) {
                return $this->error('订单不存在');
            }

            // 查找订单
            $order = EscrowOrder::find($mapping->order_id);
            if (!$order) {
                return $this->error('订单不存在');
            }

            return $this->successWithData([
                'order_no' => $order->order_no,
                'type' => $order->type,
                'amount' => $order->amount,
                'cny_amount' => $order->total_price,
                'rate' => $order->price,
                'fee' => $order->fee,
                'status' => $order->status,
                'tx_hash' => $order->tx_hash,
                'created_at' => $order->created_at->toDateTimeString(),
                'paid_at' => $order->paid_at ? $order->paid_at->toDateTimeString() : null,
                'completed_at' => $order->completed_at ? $order->completed_at->toDateTimeString() : null,
                'cancelled_at' => $order->cancelled_at ? $order->cancelled_at->toDateTimeString() : null,
                'cancel_reason' => $order->cancel_reason,
            ]);
        } catch (\Exception $e) {
            Log::error('B端API查询订单失败', [
                'merchant_id' => $merchant->id,
                'order_no' => $orderNo,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 查询会员余额
     */
    public function getMemberBalance(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');

        try {
            $account = BMemberAccount::where('b_merchant_id', $merchant->id)
                ->where('member_user_id', $userId)
                ->first();

            if (!$account) {
                return $this->successWithData([
                    'usdt_balance' => '0.000000',
                    'usdt_frozen' => '0.000000',
                    'cny_balance' => '0.00',
                    'cny_frozen' => '0.00',
                    'total_buy_amount' => '0.000000',
                    'total_sell_amount' => '0.000000',
                    'total_orders' => 0,
                ]);
            }

            return $this->successWithData([
                'usdt_balance' => $account->usdt_balance,
                'usdt_frozen' => $account->usdt_frozen,
                'cny_balance' => $account->cny_balance,
                'cny_frozen' => $account->cny_frozen,
                'total_buy_amount' => $account->total_buy_amount,
                'total_sell_amount' => $account->total_sell_amount,
                'total_orders' => $account->total_orders,
                'status' => $account->status,
                'last_trade_at' => $account->last_trade_at ? $account->last_trade_at->toDateTimeString() : null,
            ]);
        } catch (\Exception $e) {
            Log::error('B端API查询会员余额失败', [
                'merchant_id' => $merchant->id,
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 脱敏账号
     */
    protected function maskAccountNumber($accountNumber)
    {
        $length = strlen($accountNumber);
        if ($length <= 8) {
            return str_repeat('*', $length);
        }
        return substr($accountNumber, 0, 4) . str_repeat('*', $length - 8) . substr($accountNumber, -4);
    }

    /**
     * 发送回调通知
     */
    protected function sendCallback($merchant, $order, $mapping)
    {
        try {
            $apiConfig = \App\Models\BMerchantApiConfig::where('merchant_id', $merchant->id)->first();
            if (!$apiConfig || !$apiConfig->notify_url) {
                return;
            }

            $params = [
                'merchant_code' => $merchant->merchant_code,
                'order_no' => $order->order_no,
                'status' => $order->status,
                'amount' => $order->amount,
                'cny_amount' => $order->total_price,
                'tx_hash' => $order->tx_hash,
                'timestamp' => time(),
            ];

            // 生成签名
            ksort($params);
            $signStr = http_build_query($params) . '&secret=' . $apiConfig->api_secret;
            $params['sign'] = md5($signStr);

            // 发送回调
            $response = \Illuminate\Support\Facades\Http::timeout(10)
                ->post($apiConfig->notify_url, $params);

            Log::info('B端API回调通知', [
                'merchant_id' => $merchant->id,
                'order_no' => $order->order_no,
                'notify_url' => $apiConfig->notify_url,
                'response' => $response->body(),
            ]);
        } catch (\Exception $e) {
            Log::error('B端API回调通知失败', [
                'merchant_id' => $merchant->id,
                'order_no' => $order->order_no,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
