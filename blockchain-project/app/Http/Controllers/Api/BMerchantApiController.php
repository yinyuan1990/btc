<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiController;
use App\Models\BMerchant;
use App\Models\BMerchantOrderMapping;
use App\Models\EscrowOrder;
use App\Models\ExchangeRate;
use App\Models\RateConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BMerchantApiController extends ApiController
{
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

            // 获取商户费率配置
            $rateConfig = RateConfig::where('merchant_id', $merchant->id)->first();
            $feeRate = $rateConfig ? $rateConfig->fee_rate : 0.02; // 默认2%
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
     * 创建买单（会员买USDT）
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
                // 获取汇率
                $rate = ExchangeRate::where('from_currency', 'CNY')
                    ->where('to_currency', 'USDT')
                    ->latest()
                    ->first();

                if (!$rate) {
                    throw new \Exception('汇率数据不存在');
                }

                // 获取费率配置
                $rateConfig = RateConfig::where('merchant_id', $merchant->id)->first();
                $feeRate = $rateConfig ? $rateConfig->fee_rate : 0.02;
                $rateMarkup = $rateConfig ? $rateConfig->rate_markup : 0.05;

                // 计算金额
                $buyRate = $rate->rate * (1 + $rateMarkup);
                $cnyAmount = $amount * $buyRate;
                $fee = $amount * $feeRate;
                $actualAmount = $amount - $fee;

                // 匹配承兑商（简化版，实际需要更复杂的匹配逻辑）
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
                    'buyer_id' => null, // B端用户没有系统账户
                    'seller_id' => $otcMerchant->user_id,
                    'merchant_id' => $otcMerchant->id,
                    'b_merchant_id' => $merchant->id,
                    'amount' => $amount,
                    'price' => $buyRate,
                    'total_price' => $cnyAmount,
                    'fee' => $fee,
                    'status' => 'pending',
                    'payment_method' => 'bank', // 默认银行卡
                    'expires_at' => now()->addMinutes(30),
                ]);

                // 创建订单映射
                BMerchantOrderMapping::create([
                    'merchant_id' => $merchant->id,
                    'merchant_user_id' => $userId,
                    'merchant_user_name' => $userName,
                    'order_id' => $order->id,
                    'order_no' => $orderNo,
                ]);

                // 获取承兑商收款方式
                $paymentMethods = \App\Models\UserPayment::where('user_id', $otcMerchant->user_id)
                    ->where('status', 1)
                    ->get()
                    ->map(function ($payment) {
                        return [
                            'type' => $payment->type,
                            'bank_name' => $payment->bank_name ?? null,
                            'account_name' => $payment->account_name,
                            'account_number' => $this->maskAccountNumber($payment->account),
                        ];
                    });

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'amount' => $amount,
                    'cny_amount' => round($cnyAmount, 2),
                    'rate' => round($buyRate, 4),
                    'fee' => round($fee, 2),
                    'merchant' => [
                        'name' => $otcMerchant->name ?? '承兑商',
                        'payment_methods' => $paymentMethods,
                    ],
                    'expire_at' => $order->expires_at->toDateTimeString(),
                    'status' => 'pending',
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
     * 创建卖单（会员卖USDT）
     */
    public function createSellOrder(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
            'user_name' => 'required|string|max:100',
            'amount' => 'required|numeric|min:10',
            'wallet_address' => 'required|regex:/^0x[a-fA-F0-9]{40}$/',
            'payment_method' => 'required|array',
            'payment_method.type' => 'required|in:bank,alipay,wechat',
            'payment_method.account_name' => 'required|string',
            'payment_method.account_number' => 'required|string',
            'notify_url' => 'nullable|url',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');
        $userName = $request->input('user_name');
        $amount = $request->input('amount');
        $walletAddress = $request->input('wallet_address');
        $paymentMethod = $request->input('payment_method');
        $notifyUrl = $request->input('notify_url');

        try {
            return DB::transaction(function () use ($merchant, $userId, $userName, $amount, $walletAddress, $paymentMethod, $notifyUrl) {
                // 获取汇率
                $rate = ExchangeRate::where('from_currency', 'CNY')
                    ->where('to_currency', 'USDT')
                    ->latest()
                    ->first();

                if (!$rate) {
                    throw new \Exception('汇率数据不存在');
                }

                // 获取费率配置
                $rateConfig = RateConfig::where('merchant_id', $merchant->id)->first();
                $feeRate = $rateConfig ? $rateConfig->fee_rate : 0.02;
                $rateMarkup = $rateConfig ? $rateConfig->rate_markup : 0.05;

                // 计算金额
                $sellRate = $rate->rate * (1 - $rateMarkup);
                $cnyAmount = $amount * $sellRate;
                $fee = $amount * $feeRate;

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
                    'seller_id' => null, // B端用户没有系统账户
                    'merchant_id' => $otcMerchant->id,
                    'b_merchant_id' => $merchant->id,
                    'amount' => $amount,
                    'price' => $sellRate,
                    'total_price' => $cnyAmount,
                    'fee' => $fee,
                    'status' => 'pending',
                    'payment_method' => $paymentMethod['type'],
                    'payment_account' => json_encode($paymentMethod),
                    'seller_wallet_address' => $walletAddress,
                    'expires_at' => now()->addMinutes(30),
                ]);

                // 创建订单映射
                BMerchantOrderMapping::create([
                    'merchant_id' => $merchant->id,
                    'merchant_user_id' => $userId,
                    'merchant_user_name' => $userName,
                    'order_id' => $order->id,
                    'order_no' => $orderNo,
                ]);

                // TODO: 调用智能合约托管USDT
                $txHash = '0x' . bin2hex(random_bytes(32)); // 模拟交易哈希

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'amount' => $amount,
                    'cny_amount' => round($cnyAmount, 2),
                    'rate' => round($sellRate, 4),
                    'fee' => round($fee, 2),
                    'contract_address' => env('ESCROW_CONTRACT_ADDRESS', '0x0000000000000000000000000000000000000000'),
                    'tx_hash' => $txHash,
                    'expire_at' => $order->expires_at->toDateTimeString(),
                    'status' => 'pending',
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
     * 确认付款（买单）
     */
    public function confirmPayment(Request $request, $orderNo)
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

            // 验证订单状态
            if ($order->status !== 'pending') {
                return $this->error('订单状态不正确');
            }

            // 验证订单类型
            if ($order->type !== 'buy') {
                return $this->error('只有买单可以确认付款');
            }

            // 更新订单状态
            $order->status = 'paid';
            $order->paid_at = now();
            $order->save();

            // TODO: 发送通知给承兑商

            return $this->successWithData([
                'order_no' => $orderNo,
                'status' => 'paid',
            ], '已通知承兑商确认');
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
     * 确认收款（卖单）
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
                    throw new \Exception('订单状态不正确');
                }

                // 验证订单类型
                if ($order->type !== 'sell') {
                    throw new \Exception('只有卖单可以确认收款');
                }

                // TODO: 调用智能合约释放USDT
                $txHash = '0x' . bin2hex(random_bytes(32)); // 模拟交易哈希

                // 更新订单状态
                $order->status = 'completed';
                $order->completed_at = now();
                $order->tx_hash = $txHash;
                $order->save();

                // 发送回调通知
                $this->sendCallback($merchant, $order, $mapping);

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'status' => 'completed',
                    'tx_hash' => $txHash,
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

                // TODO: 如果是卖单，调用智能合约退回USDT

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
     * 订单列表查询
     */
    public function getOrderList(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'status' => 'nullable|string|in:pending,paid,completed,cancelled,timeout',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'page' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:1|max:100',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $status = $request->input('status');
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        try {
            // 查询订单映射
            $query = BMerchantOrderMapping::where('merchant_id', $merchant->id);

            // 关联订单表
            $query->join('escrow_orders', 'b_merchant_order_mappings.order_id', '=', 'escrow_orders.id');

            // 按状态筛选
            if ($status) {
                $query->where('escrow_orders.status', $status);
            }

            // 按日期范围筛选
            if ($startDate) {
                $query->whereDate('escrow_orders.created_at', '>=', $startDate);
            }
            if ($endDate) {
                $query->whereDate('escrow_orders.created_at', '<=', $endDate);
            }

            // 排序
            $query->orderBy('escrow_orders.created_at', 'desc');

            // 分页
            $total = $query->count();
            $orders = $query->skip(($page - 1) * $pageSize)
                ->take($pageSize)
                ->select([
                    'escrow_orders.order_no',
                    'escrow_orders.type',
                    'escrow_orders.amount',
                    'escrow_orders.total_price as cny_amount',
                    'escrow_orders.status',
                    'escrow_orders.created_at',
                    'escrow_orders.completed_at',
                ])
                ->get()
                ->map(function ($order) {
                    return [
                        'order_no' => $order->order_no,
                        'type' => $order->type,
                        'amount' => $order->amount,
                        'cny_amount' => $order->cny_amount,
                        'status' => $order->status,
                        'created_at' => $order->created_at,
                        'completed_at' => $order->completed_at,
                    ];
                });

            return $this->successWithData([
                'list' => $orders,
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
            ]);
        } catch (\Exception $e) {
            Log::error('B端API查询订单列表失败', [
                'merchant_id' => $merchant->id,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 查询保证金余额
     */
    public function getDepositBalance(Request $request)
    {
        $merchant = $request->input('b_merchant');

        try {
            return $this->successWithData([
                'total_balance' => $merchant->deposit_balance ?? 0,
                'available_balance' => ($merchant->deposit_balance ?? 0) - ($merchant->frozen_balance ?? 0),
                'frozen_balance' => $merchant->frozen_balance ?? 0,
                'currency' => 'USDT',
            ]);
        } catch (\Exception $e) {
            Log::error('B端API查询保证金失败', [
                'merchant_id' => $merchant->id,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 保证金充值申请
     */
    public function applyDeposit(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'amount' => 'required|numeric|min:100',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $amount = $request->input('amount');

        try {
            // 创建充值申请记录
            $deposit = \App\Models\BMerchantDeposit::create([
                'merchant_id' => $merchant->id,
                'type' => 'deposit',
                'amount' => $amount,
                'status' => 'pending',
            ]);

            // 生成或获取充值地址
            $depositAddress = config('blockchain.bsc.platform_address');

            return $this->successWithData([
                'deposit_id' => $deposit->id,
                'amount' => $amount,
                'deposit_address' => $depositAddress,
                'status' => 'pending',
                'created_at' => $deposit->created_at->toDateTimeString(),
            ], '充值申请已创建');
        } catch (\Exception $e) {
            Log::error('B端API充值申请失败', [
                'merchant_id' => $merchant->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 保证金提现申请
     */
    public function applyWithdraw(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'amount' => 'required|numeric|min:10',
            'address' => 'required|regex:/^0x[a-fA-F0-9]{40}$/',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $amount = $request->input('amount');
        $address = $request->input('address');

        try {
            return DB::transaction(function () use ($merchant, $amount, $address) {
                // 检查可用余额
                $availableBalance = $merchant->deposit_balance - $merchant->frozen_balance;
                if ($availableBalance < $amount) {
                    throw new \Exception('可用余额不足');
                }

                // 检查是否有进行中的订单
                $activeOrders = BMerchantOrderMapping::where('merchant_id', $merchant->id)
                    ->join('escrow_orders', 'b_merchant_order_mappings.order_id', '=', 'escrow_orders.id')
                    ->whereIn('escrow_orders.status', ['pending', 'paid'])
                    ->count();

                if ($activeOrders > 0) {
                    throw new \Exception('存在进行中的订单，无法提现');
                }

                // 创建提现申请记录
                $withdraw = \App\Models\BMerchantDeposit::create([
                    'merchant_id' => $merchant->id,
                    'type' => 'withdraw',
                    'amount' => $amount,
                    'address' => $address,
                    'status' => 'pending',
                ]);

                // 冻结提现金额
                $merchant->frozen_balance += $amount;
                $merchant->save();

                return $this->successWithData([
                    'withdraw_id' => $withdraw->id,
                    'amount' => $amount,
                    'address' => $address,
                    'status' => 'pending',
                    'fee' => 0,
                    'created_at' => $withdraw->created_at->toDateTimeString(),
                ], '提现申请已提交');
            });
        } catch (\Exception $e) {
            Log::error('B端API提现申请失败', [
                'merchant_id' => $merchant->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 查询充值记录
     */
    public function getDepositRecords(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'status' => 'nullable|string|in:pending,processing,completed,rejected',
            'page' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:1|max:100',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $status = $request->input('status');
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        try {
            $query = \App\Models\BMerchantDeposit::where('merchant_id', $merchant->id)
                ->where('type', 'deposit');

            if ($status) {
                $query->where('status', $status);
            }

            $query->orderBy('created_at', 'desc');

            $total = $query->count();
            $records = $query->skip(($page - 1) * $pageSize)
                ->take($pageSize)
                ->get()
                ->map(function ($record) {
                    return [
                        'id' => $record->id,
                        'type' => 'deposit',
                        'amount' => $record->amount,
                        'status' => $record->status,
                        'tx_hash' => $record->tx_hash,
                        'created_at' => $record->created_at->toDateTimeString(),
                        'completed_at' => $record->completed_at ? $record->completed_at->toDateTimeString() : null,
                    ];
                });

            return $this->successWithData([
                'list' => $records,
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
            ]);
        } catch (\Exception $e) {
            Log::error('B端API查询充值记录失败', [
                'merchant_id' => $merchant->id,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 查询提现记录
     */
    public function getWithdrawRecords(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'status' => 'nullable|string|in:pending,processing,completed,rejected',
            'page' => 'nullable|integer|min:1',
            'page_size' => 'nullable|integer|min:1|max:100',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $status = $request->input('status');
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        try {
            $query = \App\Models\BMerchantDeposit::where('merchant_id', $merchant->id)
                ->where('type', 'withdraw');

            if ($status) {
                $query->where('status', $status);
            }

            $query->orderBy('created_at', 'desc');

            $total = $query->count();
            $records = $query->skip(($page - 1) * $pageSize)
                ->take($pageSize)
                ->get()
                ->map(function ($record) {
                    return [
                        'id' => $record->id,
                        'type' => 'withdraw',
                        'amount' => $record->amount,
                        'address' => $record->address,
                        'status' => $record->status,
                        'tx_hash' => $record->tx_hash,
                        'created_at' => $record->created_at->toDateTimeString(),
                        'completed_at' => $record->completed_at ? $record->completed_at->toDateTimeString() : null,
                    ];
                });

            return $this->successWithData([
                'list' => $records,
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
            ]);
        } catch (\Exception $e) {
            Log::error('B端API查询提现记录失败', [
                'merchant_id' => $merchant->id,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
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
