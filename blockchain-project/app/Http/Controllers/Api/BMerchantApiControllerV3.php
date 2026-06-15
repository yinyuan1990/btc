<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\ApiController;
use App\Models\BMerchant;
use App\Models\BMemberAccount;
use App\Models\BMemberWithdrawal;
use App\Models\BMemberBalanceLog;
use App\Models\BMerchantOrderMapping;
use App\Models\EscrowOrder;
use App\Models\ExchangeRate;
use App\Services\BMemberAccountService;
use App\Services\Blockchain\ContractService;
use App\Services\Escrow\MerchantMatchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * B端会员API控制器 V3
 * 
 * 解决问题：
 * 1. 客服裁决只有两种结果
 * 2. 用户充/提币不走合约
 * 3. C2C交易不设交易大厅，只根据条件撮合
 * 4. B端会员没有分润和上级代理
 * 5. 承兑商须要选择收款方式
 * 6. B端会员出售/购买USDT都走B端平台钱包
 * 7. 承兑商匹配订单后的操作流程
 */
class BMerchantApiControllerV3 extends ApiController
{
    protected $memberAccountService;
    protected $contractService;
    protected $merchantMatchService;

    public function __construct(
        BMemberAccountService $memberAccountService,
        ContractService $contractService,
        MerchantMatchService $merchantMatchService
    ) {
        $this->memberAccountService = $memberAccountService;
        $this->contractService = $contractService;
        $this->merchantMatchService = $merchantMatchService;
    }

    /**
     * 问题6 & 7：会员卖单（会员卖USDT收CNY）
     * 
     * 流程：
     * 1. 会员发起卖单
     * 2. 检查会员账面余额
     * 3. 冻结会员账面余额
     * 4. 匹配承兑商（按条件：金额、收款方式、队列）
     * 5. B端平台钱包向合约转账（锁定USDT）
     * 6. 创建订单
     * 7. 承兑商看到订单后，转账CNY到平台银行账户
     * 8. 承兑商上传转账凭证，点击"我已付款"
     * 9. 客服审核转账凭证
     * 10. 客服确认收到CNY后，点击"释放USDT"
     * 11. 合约自动释放USDT给承兑商（包含分润）
     * 12. 扣除会员冻结的USDT
     * 13. 平台财务打款CNY给会员
     */
    public function createSellOrder(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
            'user_name' => 'required|string|max:100',
            'amount' => 'required|numeric|min:500|max:50000', // 单笔500-50000 CNY
            'pay_type' => 'required|in:bank,alipay,wechat', // 问题5：必须选择收款方式
            'notify_url' => 'nullable|url',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');
        $userName = $request->input('user_name');
        $cnyAmount = $request->input('amount'); // 注意：这里是CNY金额
        $payType = $request->input('pay_type');
        $notifyUrl = $request->input('notify_url');

        try {
            return DB::transaction(function () use ($merchant, $userId, $userName, $cnyAmount, $payType, $notifyUrl) {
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

                // 计算USDT金额
                $sellRate = $rate->rate;
                $usdtAmount = bcdiv($cnyAmount, (string)$sellRate, 6);

                // 2. 检查会员USDT余额（问题6：会员余额是账面数字）
                if (!$memberAccount->hasEnoughUsdt($usdtAmount)) {
                    throw new \Exception('USDT余额不足，当前余额：' . $memberAccount->usdt_balance . ' USDT');
                }

                // 获取费率配置（使用B端平台的费率）
                $feeRate = $merchant->sell_fee_rate ?? 0.02; // 2%
                
                // 计算手续费
                $fee = bcmul($cnyAmount, (string)$feeRate, 2);
                $actualCnyAmount = bcsub($cnyAmount, $fee, 2); // 会员实际收到的CNY

                // 3. 匹配承兑商（问题3：不设交易大厅，只根据条件撮合）
                $otcMerchant = $this->merchantMatchService->matchMerchant(
                    'sell',
                    $usdtAmount,
                    $cnyAmount,
                    $payType
                );

                if (!$otcMerchant) {
                    throw new \Exception('暂无符合条件的承兑商，请稍后重试');
                }

                // 生成订单号
                $orderNo = 'SELL' . date('YmdHis') . rand(1000, 9999);

                // 创建订单
                $order = EscrowOrder::create([
                    'order_no' => $orderNo,
                    'type' => 'sell',
                    'buyer_id' => $otcMerchant->user_id, // 承兑商是买家
                    'seller_id' => null, // B端会员没有系统账户
                    'merchant_id' => $otcMerchant->id,
                    'b_merchant_id' => $merchant->id,
                    'b_member_account_id' => $memberAccount->id,
                    'amount' => $usdtAmount,
                    'price' => $sellRate,
                    'total_price' => $cnyAmount,
                    'fee' => $fee,
                    'actual_amount' => $actualCnyAmount, // 会员实际收到的CNY
                    'pay_type' => $payType, // 问题5：记录收款方式
                    'status' => 'pending',
                    'expires_at' => now()->addMinutes(30),
                ]);

                // 4. 冻结会员USDT（账面余额）
                $this->memberAccountService->sellUsdt($memberAccount->id, $usdtAmount, $order->id);

                // 5. B端平台钱包向合约转账（问题6：从B端平台钱包支出）
                try {
                    $platformWalletAddress = env('B_PLATFORM_WALLET_ADDRESS');
                    
                    if (!$platformWalletAddress) {
                        throw new \Exception('B端平台钱包地址未配置');
                    }

                    // 问题7：匹配后，B端平台钱包立即向合约转账锁定USDT
                    $txHash = $this->contractService->lockUSDT(
                        $order->id,
                        $platformWalletAddress,
                        $usdtAmount,
                        2 // 卖单
                    );

                    $order->tx_hash = $txHash;
                    $order->contract_locked_at = now(); // 记录合约锁定时间
                    $order->save();
                } catch (\Exception $e) {
                    // 合约调用失败，回滚会员余额
                    $this->memberAccountService->cancelSellOrder($memberAccount->id, $usdtAmount, $order->id);
                    
                    Log::error('B端平台钱包向合约转账失败', [
                        'order_id' => $order->id,
                        'amount' => $usdtAmount,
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

                // 获取平台收款账户信息
                $platformPayment = [
                    'type' => 'bank',
                    'bank_name' => env('PLATFORM_BANK_NAME', '中国银行'),
                    'account_name' => env('PLATFORM_BANK_ACCOUNT_NAME', 'XX平台'),
                    'account_number' => $this->maskAccountNumber(env('PLATFORM_BANK_ACCOUNT', '6222...')),
                ];

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'usdt_amount' => $usdtAmount,
                    'cny_amount' => round($cnyAmount, 2),
                    'actual_cny_amount' => round($actualCnyAmount, 2),
                    'rate' => round($sellRate, 4),
                    'fee' => round($fee, 2),
                    'platform_payment' => $platformPayment,
                    'merchant' => [
                        'name' => $otcMerchant->name ?? '承兑商',
                    ],
                    'expire_at' => $order->expires_at->toDateTimeString(),
                    'status' => 'pending',
                    'tx_hash' => $order->tx_hash,
                    'tips' => '订单已创建，等待承兑商付款CNY到平台银行账户',
                ], '订单创建成功');
            });
        } catch (\Exception $e) {
            Log::error('B端API创建卖单失败', [
                'merchant_id' => $merchant->id,
                'user_id' => $userId,
                'amount' => $cnyAmount,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 问题6 & 7：会员买单（会员买USDT付CNY）
     * 
     * 流程：
     * 1. 会员发起买单
     * 2. 匹配承兑商（按条件：金额、收款方式、队列）
     * 3. 承兑商钱包向合约转账（锁定USDT）
     * 4. 创建订单
     * 5. 会员转账CNY到平台银行账户
     * 6. 会员上传转账凭证，点击"我已付款"
     * 7. 客服审核转账凭证
     * 8. 客服确认收到CNY后，点击"释放USDT"
     * 9. 合约自动释放USDT到B端平台钱包（问题6：不是会员钱包！）
     * 10. 增加会员账面USDT余额
     * 11. 平台财务打款CNY给承兑商
     */
    public function createBuyOrder(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
            'user_name' => 'required|string|max:100',
            'amount' => 'required|numeric|min:500|max:50000', // 单笔500-50000 CNY
            'pay_type' => 'required|in:bank,alipay,wechat', // 问题5：必须选择收款方式
            'notify_url' => 'nullable|url',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');
        $userName = $request->input('user_name');
        $cnyAmount = $request->input('amount'); // 注意：这里是CNY金额
        $payType = $request->input('pay_type');
        $notifyUrl = $request->input('notify_url');

        try {
            return DB::transaction(function () use ($merchant, $userId, $userName, $cnyAmount, $payType, $notifyUrl) {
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

                // 计算USDT金额
                $buyRate = $rate->rate;
                $usdtAmount = bcdiv($cnyAmount, (string)$buyRate, 6);

                // 获取费率配置
                $feeRate = $merchant->buy_fee_rate ?? 0.02; // 2%
                
                // 计算手续费
                $fee = bcmul($usdtAmount, (string)$feeRate, 6);
                $actualUsdtAmount = bcsub($usdtAmount, $fee, 6); // 会员实际收到的USDT

                // 2. 匹配承兑商（问题3：不设交易大厅，只根据条件撮合）
                $otcMerchant = $this->merchantMatchService->matchMerchant(
                    'buy',
                    $usdtAmount,
                    $cnyAmount,
                    $payType
                );

                if (!$otcMerchant) {
                    throw new \Exception('暂无符合条件的承兑商，请稍后重试');
                }

                // 生成订单号
                $orderNo = 'BUY' . date('YmdHis') . rand(1000, 9999);

                // 创建订单
                $order = EscrowOrder::create([
                    'order_no' => $orderNo,
                    'type' => 'buy',
                    'buyer_id' => null, // B端会员没有系统账户
                    'seller_id' => $otcMerchant->user_id, // 承兑商是卖家
                    'merchant_id' => $otcMerchant->id,
                    'b_merchant_id' => $merchant->id,
                    'b_member_account_id' => $memberAccount->id,
                    'amount' => $usdtAmount,
                    'price' => $buyRate,
                    'total_price' => $cnyAmount,
                    'fee' => $fee,
                    'actual_amount' => $actualUsdtAmount, // 会员实际收到的USDT
                    'pay_type' => $payType, // 问题5：记录收款方式
                    'status' => 'pending',
                    'expires_at' => now()->addMinutes(30),
                ]);

                // 3. 承兑商钱包向合约转账（问题7：匹配后，承兑商立即向合约转账锁定USDT）
                try {
                    $acceptorWalletAddress = $otcMerchant->wallet_address;
                    
                    if (!$acceptorWalletAddress) {
                        throw new \Exception('承兑商钱包地址未配置');
                    }

                    $txHash = $this->contractService->lockUSDT(
                        $order->id,
                        $acceptorWalletAddress,
                        $usdtAmount,
                        1 // 买单
                    );

                    $order->tx_hash = $txHash;
                    $order->contract_locked_at = now(); // 记录合约锁定时间
                    $order->save();
                } catch (\Exception $e) {
                    Log::error('承兑商钱包向合约转账失败', [
                        'order_id' => $order->id,
                        'merchant_id' => $otcMerchant->id,
                        'amount' => $usdtAmount,
                        'error' => $e->getMessage(),
                    ]);

                    // 订单创建失败
                    $order->status = 'failed';
                    $order->cancel_reason = '承兑商钱包转账失败';
                    $order->save();

                    throw new \Exception('承兑商钱包转账失败，请稍后重试');
                }

                // 创建订单映射
                BMerchantOrderMapping::create([
                    'merchant_id' => $merchant->id,
                    'merchant_user_id' => $userId,
                    'merchant_user_name' => $userName,
                    'order_id' => $order->id,
                    'order_no' => $orderNo,
                ]);

                // 获取平台收款账户信息
                $platformPayment = [
                    'type' => 'bank',
                    'bank_name' => env('PLATFORM_BANK_NAME', '中国银行'),
                    'account_name' => env('PLATFORM_BANK_ACCOUNT_NAME', 'XX平台'),
                    'account_number' => $this->maskAccountNumber(env('PLATFORM_BANK_ACCOUNT', '6222...')),
                ];

                return $this->successWithData([
                    'order_no' => $orderNo,
                    'usdt_amount' => $usdtAmount,
                    'actual_usdt_amount' => $actualUsdtAmount,
                    'cny_amount' => round($cnyAmount, 2),
                    'rate' => round($buyRate, 4),
                    'fee' => round($fee, 6),
                    'platform_payment' => $platformPayment,
                    'merchant' => [
                        'name' => $otcMerchant->name ?? '承兑商',
                    ],
                    'expire_at' => $order->expires_at->toDateTimeString(),
                    'status' => 'pending',
                    'tx_hash' => $order->tx_hash,
                    'tips' => '订单已创建，请转账CNY到平台银行账户，并上传转账凭证',
                ], '订单创建成功');
            });
        } catch (\Exception $e) {
            Log::error('B端API创建买单失败', [
                'merchant_id' => $merchant->id,
                'user_id' => $userId,
                'amount' => $cnyAmount,
                'error' => $e->getMessage(),
            ]);
            return $this->error($e->getMessage());
        }
    }

    /**
     * 问题2：会员申请提现USDT（不走合约，走系统提供的钱包地址）
     */
    public function withdrawUsdt(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'user_id' => 'required|string|max:100',
            'amount' => 'required|numeric|min:10',
            'address' => 'required|string', // 提现地址
            'network' => 'required|string|in:BSC,ETH,TRC20',
        ])) return $vr;

        $merchant = $request->input('b_merchant');
        $userId = $request->input('user_id');
        $amount = $request->input('amount');
        $address = $request->input('address');
        $network = $request->input('network');

        try {
            return DB::transaction(function () use ($merchant, $userId, $amount, $address, $network) {
                // 1. 获取会员账户
                $memberAccount = BMemberAccount::where('b_merchant_id', $merchant->id)
                    ->where('member_user_id', $userId)
                    ->lockForUpdate()
                    ->first();

                if (!$memberAccount) {
                    throw new \Exception('会员账户不存在');
                }

                // 2. 检查余额
                if (!$memberAccount->hasEnoughUsdt($amount)) {
                    throw new \Exception('USDT余额不足，当前余额：' . $memberAccount->usdt_balance . ' USDT');
                }

                // 3. 冻结余额
                $memberAccount->usdt_balance = bcsub($memberAccount->usdt_balance, $amount, 6);
                $memberAccount->usdt_frozen = bcadd($memberAccount->usdt_frozen, $amount, 6);
                $memberAccount->save();

                // 4. 创建提现申请
                $withdrawal = BMemberWithdrawal::create([
                    'b_merchant_id' => $merchant->id,
                    'b_member_account_id' => $memberAccount->id,
                    'amount' => $amount,
                    'address' => $address,
                    'network' => $network,
                    'status' => 'pending',
                    'fee' => 0, // 提现手续费
                ]);

                // 5. 记录日志
                BMemberBalanceLog::create([
                    'b_member_account_id' => $memberAccount->id,
                    'type' => 'withdraw_apply',
                    'amount' => '-' . $amount,
                    'balance_after' => $memberAccount->usdt_balance,
                    'frozen_after' => $memberAccount->usdt_frozen,
                    'withdrawal_id' => $withdrawal->id,
                    'remark' => '申请提现USDT',
                ]);

                return $this->successWithData([
                    'withdrawal_id' => $withdrawal->id,
                    'amount' => $amount,
                    'address' => $address,
                    'network' => $network,
                    'status' => 'pending',
                    'tips' => '提现申请已提交，等待客服审核。审核通过后，USDT将从B端平台钱包转账到您的地址。',
                ], '提现申请已提交，等待审核');
            });
        } catch (\Exception $e) {
            Log::error('会员申请提现USDT失败', [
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
    private function maskAccountNumber($accountNumber)
    {
        if (strlen($accountNumber) <= 8) {
            return $accountNumber;
        }
        return substr($accountNumber, 0, 4) . '****' . substr($accountNumber, -4);
    }
}
