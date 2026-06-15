<?php

namespace App\Services\Escrow;

use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\OrderProfitLog;
use App\Models\Escrow\GaCommissionSummary;
use App\Models\Escrow\GaCommissionLog;
use App\Services\ConfigService;
use App\Services\ProfitShareService;
use App\Exceptions\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Log;
use App\Services\Escrow\AuditLogService;
use App\Services\Blockchain\BlockchainServiceFactory;
use App\Services\Blockchain\BlockchainServiceInterface;
use App\Models\User;
use App\Events\OrderStatusChanged;
use App\Events\BalanceChanged;
use Illuminate\Support\Facades\Cache;

class EscrowOrderService
{
    protected MemberAssetService $assetService;
    protected ContractService $contractService;
    protected LuminEngineService $engineService;
    protected ChatService $chatService;
    protected ConfigService $configService;
    protected ProfitShareService $profitShareService;
    protected AuditLogService $auditLogService;
    protected BlockchainServiceInterface $blockchain;

    private function hy(string $msg, array $data = []): void
    {
        $time = date('Y-m-d H:i:s');
        $line = "[{$time}] [EscrowOrder] {$msg}";
        if ($data) {
            $line .= ' | ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $line .= "\n";
        @file_put_contents(storage_path('logs/hy.log'), $line, FILE_APPEND | LOCK_EX);
    }

    public function __construct(
        MemberAssetService $assetService, 
        ContractService $contractService,
        LuminEngineService $engineService,
        ChatService $chatService,
        ConfigService $configService,
        ProfitShareService $profitShareService,
        AuditLogService $auditLogService
    ) {
        $this->assetService = $assetService;
        $this->contractService = $contractService;
        $this->engineService = $engineService;
        $this->chatService = $chatService;
        $this->configService = $configService;
        $this->profitShareService = $profitShareService;
        $this->auditLogService = $auditLogService;
        $this->blockchain = BlockchainServiceFactory::create();
    }

    private static $STATUS_TEXT = [
        EscrowOrder::STATUS_PENDING => '待匹配',
        EscrowOrder::STATUS_LOCKED => '已锁定',
        EscrowOrder::STATUS_PAID => '已付款',
        EscrowOrder::STATUS_COMPLETED => '已完成',
        EscrowOrder::STATUS_CANCELLED => '已取消',
        EscrowOrder::STATUS_ARBITRATING => '仲裁中',
    ];

    /**
     * 价差利润分配（新版四方模式）
     * 买U利润 = 会员付的法币 ÷ 实时汇率 − 购买U数量
     * 卖U利润 = 锁定U数量 − 承兑商付的法币 ÷ 实时汇率
     */
    protected function distributeSpreadProfit(EscrowOrder $order): void
    {
        $rateService = app(RateConfigService::class);
        $rateConfig = $rateService->getCurrentRate();
        $baseRate = (string) $rateConfig['base_rate'];

        if (bccomp($baseRate, '0', 4) <= 0) {
            $this->lr($order, '跳过：基础汇率为0');
            return;
        }

        $profitShareConfig = $this->configService->getProfitShareConfig();
        $isBuy = $order->order_type === EscrowOrder::TYPE_BUY;

        $actualUsdt = bcdiv((string) $order->cny_amount, $baseRate, 6);
        if ($isBuy) {
            $profit = bcsub($actualUsdt, (string) $order->usdt_amount, 6);
        } else {
            $profit = bcsub((string) $order->usdt_amount, $actualUsdt, 6);
        }

        $this->lr($order, sprintf(
            "计算: %sU | 法币%.2f | 实时汇率%s | 换算%.6fU | 利润=%.6fU",
            $order->usdt_amount, $order->cny_amount, $baseRate, $actualUsdt, $profit
        ));

        if (bccomp($profit, '0', 6) <= 0) {
            $this->lr($order, "利润<=0，跳过分配");
            return;
        }

        $merchant = OtcMerchant::find($order->merchant_id);
        if (!$merchant) {
            $this->lr($order, "找不到承兑商#{$order->merchant_id}，跳过");
            return;
        }

        $merchantBeforeDeposit = (string) $merchant->deposit_amount;

        // 利润分配记录数据
        $logData = [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'order_type' => $isBuy ? 'BUY' : 'SELL',
            'total_profit' => $profit,
            'merchant_id' => $merchant->id,
            'merchant_user_id' => $merchant->user_id,
            'created_at' => now(),
        ];

        if ($isBuy) {
            $merchantRate = $profitShareConfig['buy_merchant_rate'];
            $generalAgentRate = $profitShareConfig['buy_general_agent_rate'] ?? 0;
            $agentRate = $profitShareConfig['buy_agent_rate'];
            $platformRate = $profitShareConfig['buy_platform_rate'];

            $merchantProfit = bcmul($profit, bcdiv((string) $merchantRate, '100', 6), 6);
            $generalAgentProfit = bcmul($profit, bcdiv((string) $generalAgentRate, '100', 6), 6);
            $agentProfit = bcmul($profit, bcdiv((string) $agentRate, '100', 6), 6);
            $platformProfit = bcmul($profit, bcdiv((string) $platformRate, '100', 6), 6);

            // 1. 承兑商利润 → 保证金
            $merchant->increment('deposit_amount', $merchantProfit);
            $this->logMerchantDeposit(
                (int) $merchant->user_id, 'PROFIT', $merchantProfit,
                $merchantBeforeDeposit, bcadd($merchantBeforeDeposit, $merchantProfit, 6),
                $order->id, "买U利润分成(订单#{$order->order_no})"
            );
            $this->syncSellListingAvailable($merchant->id, $merchantProfit, 'add',
                "买U利润分成(订单#{$order->order_no})");
            $logData['merchant_rate'] = $merchantRate;
            $logData['merchant_profit'] = $merchantProfit;

            // 2. 总代理利润 → 统计记录佣金，实际归平台；由后台私下按周发放
            $logData['general_agent_rate'] = $generalAgentRate;
            $logData['general_agent_profit'] = $generalAgentProfit;
            $platformProfit = bcadd($platformProfit, $generalAgentProfit, 6);

            if (bccomp($generalAgentProfit, '0', 6) > 0 && $merchant->user_id > 0) {
                $generalAgent = $this->findGeneralAgent($merchant->user_id);
                if ($generalAgent) {
                    $this->recordGaCommission($generalAgent, $order, $generalAgentProfit);

                    $gaUser = User::where('user_id', $generalAgent->user_id)->first();
                    $logData['general_agent_id'] = $generalAgent->id;
                    $logData['general_agent_user_id'] = $generalAgent->user_id;
                    $logData['general_agent_to'] = sprintf("总代理%s 佣金记录%.6fU(归平台,待发放)",
                        $gaUser->username ?? '#'.$generalAgent->user_id, $generalAgentProfit);
                } else {
                    $logData['general_agent_to'] = '无总代理，归平台';
                }
            } else {
                $logData['general_agent_to'] = '无总代理利润或无承兑商，归平台';
            }

            // 3. 上级代理利润 → 找上级承兑商，给保证金；找不到或上级是总代理则归平台
            $agentDistributed = false;
            $referrerInfo = '';
            if (bccomp($agentProfit, '0', 6) > 0 && $merchant->user_id > 0) {
                $referrer = $this->findSuperiorMerchant($merchant->user_id);
                if ($referrer && $referrer->is_general_agent) {
                    // 总代理不能分直推会员的代理分润，归平台
                    $this->lr($order, sprintf("上级代理#%d是总代理，代理分润归平台", $referrer->id));
                    $referrer = null;
                }
                if ($referrer) {
                    $refBefore = (string) $referrer->deposit_amount;
                    $referrer->increment('deposit_amount', $agentProfit);
                    $agentDistributed = true;

                    $this->logMerchantDeposit(
                        (int) $referrer->user_id, 'AGENT_PROFIT', $agentProfit,
                        $refBefore, bcadd($refBefore, $agentProfit, 6),
                        $order->id, "代理分润(订单#{$order->order_no})"
                    );
                    $this->syncSellListingAvailable($referrer->id, $agentProfit, 'add',
                        "代理分润(订单#{$order->order_no})");

                    $refUser = User::where('user_id', $referrer->user_id)->first();
                    $referrerInfo = sprintf("上级%s 保证金(%s→%s)",
                        $refUser->username ?? '#'.$referrer->user_id,
                        $refBefore, bcadd($refBefore, $agentProfit, 6));

                    $logData['agent_id'] = $referrer->id;
                    $logData['agent_user_id'] = $referrer->user_id;
                    $logData['agent_rate'] = $agentRate;
                    $logData['agent_profit'] = $agentProfit;
                    $logData['agent_to'] = '上级承兑商保证金';
                }
            }
            if (!$agentDistributed) {
                $platformProfit = bcadd($platformProfit, $agentProfit, 6);
                $logData['agent_rate'] = $agentRate;
                $logData['agent_profit'] = $agentProfit;
                $logData['agent_to'] = '上级是总代理或无上级代理，归平台';
                $agentProfit = '0';
                $referrerInfo = '无上级或总代理直推，归平台';
            }

            // 4. 平台利润（含无总代理/无上级代理归并的部分）
            $logData['platform_rate'] = $platformRate;
            $logData['platform_profit'] = $platformProfit;

            $remarkParts = [];
            $remarkParts[] = sprintf("承兑商%.1f%%=%.6fU→保证金", $merchantRate, $merchantProfit);
            $remarkParts[] = sprintf("总代理%.1f%%=%.6fU→%s", $generalAgentRate, $generalAgentProfit, $logData['general_agent_to']);
            if ($agentDistributed) {
                $remarkParts[] = sprintf("上级代理%.1f%%=%.6fU→%s", $agentRate, $logData['agent_profit'], $referrerInfo);
            } else {
                $remarkParts[] = sprintf("上级代理%.1f%%=%.6fU→无上级,归平台", $agentRate, $logData['agent_profit']);
            }
            $remarkParts[] = sprintf("平台=%.6fU", $platformProfit);
            $logData['remark'] = implode(' | ', $remarkParts);

            $this->lr($order, sprintf(
                "买U分配: 利润%.6fU | %s",
                $profit, $logData['remark']
            ));
        } else {
            $merchantRate = $profitShareConfig['sell_merchant_rate'];
            $platformRate = $profitShareConfig['sell_platform_rate'];

            $merchantProfit = bcmul($profit, bcdiv((string) $merchantRate, '100', 6), 6);
            $platformProfit = bcmul($profit, bcdiv((string) $platformRate, '100', 6), 6);

            $merchant->increment('deposit_amount', $merchantProfit);
            $this->logMerchantDeposit(
                (int) $merchant->user_id, 'PROFIT', $merchantProfit,
                $merchantBeforeDeposit, bcadd($merchantBeforeDeposit, $merchantProfit, 6),
                $order->id, "卖U利润分成(订单#{$order->order_no})"
            );
            $this->syncSellListingAvailable($merchant->id, $merchantProfit, 'add',
                "卖U利润分成(订单#{$order->order_no})");

            $logData['merchant_rate'] = $merchantRate;
            $logData['merchant_profit'] = $merchantProfit;
            $logData['platform_rate'] = $platformRate;
            $logData['platform_profit'] = $platformProfit;
            $logData['remark'] = sprintf(
                "承兑商%.1f%%=%.6fU | 平台%.1f%%=%.6fU",
                $merchantRate, $merchantProfit, $platformRate, $platformProfit
            );

            $this->lr($order, sprintf(
                "卖U分配: 利润%.6fU | %s",
                $profit, $logData['remark']
            ));
        }

        // 写入利润分配记录
        try {
            OrderProfitLog::create($logData);
        } catch (\Exception $e) {
            Log::error("写入利润分配记录失败: " . $e->getMessage(), $logData);
        }
    }

    /**
     * 写入利润分配专属日志（storage/logs/profit_distribute.log）
     */
    protected function lr(EscrowOrder $order, string $message): void
    {
        try {
            $line = sprintf("[%s] 订单#%s(%s) %s\n",
                now()->format('Y-m-d H:i:s'),
                $order->order_no,
                $order->order_type === EscrowOrder::TYPE_BUY ? '买U' : '卖U',
                $message
            );
            $logPath = storage_path('logs/profit_distribute.log');
            file_put_contents($logPath, $line, FILE_APPEND | LOCK_EX);
        } catch (\Exception $e) {
            \Log::warning('利润分配日志写入失败: ' . $e->getMessage());
        }
    }

    /**
     * 记录承兑商保证金变动流水（asset_type=DEPOSIT）
     */
    protected function logMerchantDeposit(
        int $userId, string $changeType, string $amount,
        string $before, string $after, ?int $orderId = null, ?string $remark = null
    ): void {
        $this->assetService->logAssetChange(
            $userId, 'DEPOSIT', $changeType, $amount, $before, $after, $orderId, $remark
        );
    }

    /**
     * 同步卖U挂单库存：保证金变动时同步更新卖U挂单的可卖量
     */
    protected function syncSellListingAvailable(int $merchantId, string $amount, string $direction = 'add', string $reason = ''): void
    {
        try {
            $sellListing = \App\Models\Escrow\MerchantListing::where('merchant_id', $merchantId)
                ->where('type', \App\Models\Escrow\MerchantListing::TYPE_SELL)
                ->where('status', 1)
                ->first();
            if ($sellListing) {
                $before = (string) $sellListing->available_amount;
                if ($direction === 'add') {
                    $sellListing->available_amount = bcadd($before, $amount, 6);
                } else {
                    $sellListing->available_amount = bcsub($before, $amount, 6);
                    if (bccomp($sellListing->available_amount, '0', 6) < 0) {
                        $sellListing->available_amount = '0.000000';
                    }
                }
                $sellListing->save();
                $this->hy("syncSellListing: {$reason}", [
                    'listing_id' => $sellListing->id,
                    'direction' => $direction,
                    'amount' => $amount,
                    'before' => $before,
                    'after' => $sellListing->available_amount,
                ]);
            }
        } catch (\Exception $e) {
            \Log::warning("syncSellListingAvailable失败: " . $e->getMessage());
        }
    }

    /**
     * 记录总代理佣金（不入保证金，仅统计，由后台发放）
     */
    protected function recordGaCommission(OtcMerchant $generalAgent, EscrowOrder $order, string $amount): void
    {
        try {
            GaCommissionLog::create([
                'merchant_id' => $generalAgent->id,
                'user_id' => $generalAgent->user_id,
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'amount' => $amount,
                'type' => 'earn',
                'remark' => sprintf("订单#%s 佣金", $order->order_no),
            ]);

            $summary = GaCommissionSummary::firstOrCreate(
                ['merchant_id' => $generalAgent->id],
                ['user_id' => $generalAgent->user_id, 'total_earned' => '0', 'total_paid' => '0', 'unpaid' => '0']
            );
            $summary->increment('total_earned', $amount);
            $summary->increment('unpaid', $amount);

            $this->lr($order, sprintf("总代理#%d 佣金记录 +%.6fU (累计待发放: %.6fU)",
                $generalAgent->id, $amount, bcadd($summary->unpaid, '0', 6)));
        } catch (\Exception $e) {
            Log::error("记录总代理佣金失败: " . $e->getMessage(), [
                'ga_id' => $generalAgent->id,
                'order_id' => $order->id,
                'amount' => $amount,
            ]);
        }
    }

    /**
     * 查找上级代理（须为承兑商，仅一级）
     */
    protected function findSuperiorMerchant(int $userId): ?OtcMerchant
    {
        $user = User::find($userId);
        if (!$user || !$user->referrer) {
            return null;
        }

        return OtcMerchant::where('user_id', $user->referrer)
            ->where('status', OtcMerchant::STATUS_ACTIVE)
            ->first();
    }

    /**
     * 查找总代理：沿 referrer 链向上找到 is_general_agent=true 的承兑商
     */
    protected function findGeneralAgent(int $userId): ?OtcMerchant
    {
        $visited = [];
        $currentUserId = $userId;

        while ($currentUserId > 0 && !in_array($currentUserId, $visited)) {
            $visited[] = $currentUserId;
            $user = User::where('user_id', $currentUserId)->first();
            if (!$user || !$user->referrer) {
                break;
            }

            $ga = OtcMerchant::where('user_id', $user->referrer)
                ->where('status', OtcMerchant::STATUS_ACTIVE)
                ->where('is_general_agent', true)
                ->first();
            if ($ga) {
                return $ga;
            }

            $currentUserId = $user->referrer;
        }

        return null;
    }

    protected function broadcastOrderStatus(EscrowOrder $order, string $action = '', ?int $excludeUserId = null): void
    {
        try {
            $data = [
                'order_id'    => $order->id,
                'order_no'    => $order->order_no,
                'status'      => $order->status,
                'status_text' => self::$STATUS_TEXT[$order->status] ?? '未知',
                'usdt_amount' => (string)$order->usdt_amount,
                'cny_amount'  => (string)$order->cny_amount,
                'order_type'  => $order->order_type,
                'action'      => $action,
                'timestamp'   => now()->toIso8601String(),
            ];

            if ($order->member_id > 0 && (int)$order->member_id !== $excludeUserId) {
                broadcast(new OrderStatusChanged((int)$order->member_id, $data))->toOthers();
            }

            $merchant = OtcMerchant::find($order->merchant_id);
            if ($merchant && $merchant->user_id > 0 && (int)$merchant->user_id !== $excludeUserId) {
                broadcast(new OrderStatusChanged((int)$merchant->user_id, $data))->toOthers();
            }
        } catch (\Exception $e) {
            Log::warning('broadcastOrderStatus failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    public function broadcastOrderStatusPublic(EscrowOrder $order, string $action = '', ?int $excludeUserId = null): void
    {
        $this->broadcastOrderStatus($order, $action, $excludeUserId);
    }

    protected function broadcastBalance(int $userId, string $changeType, string $amount, string $asset = 'USDT', array $extra = []): void
    {
        try {
            $data = array_merge([
                'asset'       => $asset,
                'change_type' => $changeType,
                'amount'      => $amount,
                'timestamp'   => now()->toIso8601String(),
            ], $extra);
            broadcast(new BalanceChanged($userId, $data))->toOthers();
        } catch (\Exception $e) {
            Log::warning('broadcastBalance failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    protected function broadcastDepositChange(int $merchantId, string $changeType, string $amount, string $detail = ''): void
    {
        try {
            $merchant = OtcMerchant::find($merchantId);
            if (!$merchant) return;
            $this->broadcastBalance((int) $merchant->user_id, $changeType, $amount, 'DEPOSIT', [
                'deposit_amount' => (string) $merchant->deposit_amount,
                'detail' => $detail,
            ]);
        } catch (\Exception $e) {
            Log::warning('broadcastDepositChange failed', ['merchant_id' => $merchantId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 外汇平台回调通知（集中管理，带 3 次重试）
     * 所有外汇订单状态变更均通过此方法通知外汇平台
     */
    protected function notifyForexPlatformIfNeeded(EscrowOrder $order, string $event): void
    {
        if ($order->source !== 'forex' || !$order->forex_platform_id) {
            return;
        }

        try {
            $platform = \App\Models\ForexPlatform::find($order->forex_platform_id);
            if (!$platform || empty($platform->callback_url)) {
                return;
            }

            $payload = [
                'event'          => $event,
                'forex_order_id' => $order->forex_order_id,
                'order_no'       => $order->order_no,
                'status'         => $order->status,
                'status_text'    => $order->status_text,
                'usdt_amount'    => $order->usdt_amount,
                'cny_amount'     => $order->cny_amount,
                'chain_tx_hash'  => $order->chain_tx_hash,
                'timestamp'      => time(),
            ];

            ksort($payload);
            $payload['sign'] = md5(http_build_query($payload) . $platform->secret . $payload['timestamp']);

            $client = new \GuzzleHttp\Client(['timeout' => 10, 'connect_timeout' => 5]);
            $maxRetries = 3;
            $lastError = null;

            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $response = $client->post($platform->callback_url, ['json' => $payload]);
                    $this->hy("forex callback OK (attempt {$attempt})", [
                        'event' => $event, 'order_id' => $order->id,
                        'http_status' => $response->getStatusCode(),
                    ]);
                    return;
                } catch (\Exception $e) {
                    $lastError = $e->getMessage();
                    $this->hy("forex callback fail (attempt {$attempt}/{$maxRetries})", [
                        'event' => $event, 'order_id' => $order->id,
                        'error' => $lastError,
                    ]);
                    if ($attempt < $maxRetries) {
                        usleep($attempt * 500000);
                    }
                }
            }

            Log::warning('Forex callback failed after all retries', [
                'platform_id' => $platform->id,
                'order_id'    => $order->id,
                'event'       => $event,
                'last_error'  => $lastError,
            ]);
        } catch (\Exception $e) {
            Log::warning('notifyForexPlatformIfNeeded error', [
                'order_id' => $order->id, 'event' => $event, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 验证订单金额范围（USDT）
     */
    protected function validateAmountRange(string $usdtAmount): void
    {
        $config = $this->configService->getOrderConfig();
        $minAmount = (string)$config['min_amount'];
        $maxAmount = (string)$config['max_amount'];
        
        if (bccomp($usdtAmount, $minAmount, 6) < 0) {
            throw new \Exception("订单金额不能低于 {$minAmount} USDT");
        }
        if (bccomp($usdtAmount, $maxAmount, 6) > 0) {
            throw new \Exception("订单金额不能超过 {$maxAmount} USDT");
        }
    }

    /**
     * 创建买USDT订单（会员买）- 通过指定挂单
     * 保留给内部/B端等场景使用，前端C2C入口优先使用按条件撮合的 createBuyOrderByConditions。
     */
    public function createBuyOrder(int $memberId, int $listingId, string $usdtAmount): EscrowOrder
    {
        return DB::transaction(function () use ($memberId, $listingId, $usdtAmount) {
            $listing = MerchantListing::lockForUpdate()->findOrFail($listingId);

            if (!$listing->hasAvailableAmount($usdtAmount)) {
                throw new \Exception('承兑商可用数量不足');
            }

            $cnyAmount = bcmul($usdtAmount, $listing->price, 2);

            // 验证USDT金额范围（从配置读取）
            $this->validateAmountRange($usdtAmount);

            // 检查USDT金额范围（承兑商设定的范围，现已改为USDT单位）
            if (bccomp($usdtAmount, $listing->min_amount, 6) < 0 ||
                bccomp($usdtAmount, $listing->max_amount, 6) > 0) {
                throw new \Exception('交易金额超出承兑商设定范围');
            }

            // 检查承兑商保证金是否充足（如果开启了禁止接单）
            $depositConfig = $this->configService->getDepositConfig();
            if ($depositConfig['forbid_order']) {
                $merchant = OtcMerchant::find($listing->merchant_id);
                $checkResult = $this->configService->checkMerchantDeposit(
                    $merchant->deposit_amount,
                    $usdtAmount
                );
                
                if (!$checkResult['is_enough']) {
                    throw new \Exception('承兑商保证金不足，无法接单');
                }
            }

            $order = EscrowOrder::create([
                'order_no' => EscrowOrder::generateOrderNo(),
                'member_id' => $memberId,
                'merchant_id' => $listing->merchant_id,
                'order_type' => EscrowOrder::TYPE_BUY,
                'usdt_amount' => $usdtAmount,
                'cny_amount' => $cnyAmount,
                'price' => $listing->price,
                'status' => EscrowOrder::STATUS_PENDING,
            ]);

            // 扣减挂单可用数量
            $listing->available_amount = bcsub($listing->available_amount, $usdtAmount, 6);
            $listing->save();

            // 提交到撮合引擎
            $this->engineService->submitOrder($order);

            return $order;
        });
    }

    /**
     * 创建卖USDT订单（会员卖）- 通过指定挂单
     * 保留给内部/B端等场景使用，前端C2C入口优先使用按条件撮合的 createSellOrderByConditions。
     */
    public function createSellOrder(int $memberId, int $listingId, string $usdtAmount): EscrowOrder
    {
        return DB::transaction(function () use ($memberId, $listingId, $usdtAmount) {
            $listing = MerchantListing::lockForUpdate()->findOrFail($listingId);

            $cnyAmount = bcmul($usdtAmount, $listing->price, 2);

            // 验证USDT金额范围（从配置读取）
            $this->validateAmountRange($usdtAmount);

            // 卖U订单：承兑商是买方（出CNY收U），不需要检查保证金

            // 先冻结会员USDT余额
            if (!$this->assetService->freezeUsdt($memberId, $usdtAmount)) {
                throw new \Exception('USDT余额不足');
            }

            $order = EscrowOrder::create([
                'order_no' => EscrowOrder::generateOrderNo(),
                'member_id' => $memberId,
                'merchant_id' => $listing->merchant_id,
                'order_type' => EscrowOrder::TYPE_SELL,
                'usdt_amount' => $usdtAmount,
                'cny_amount' => $cnyAmount,
                'price' => $listing->price,
                'status' => EscrowOrder::STATUS_PENDING,
            ]);

            // 提交到撮合引擎
            $this->engineService->submitOrder($order);

            return $order;
        });
    }

    /**
     * 获取 Redis 分布式锁
     * @return string|false 成功返回锁令牌，失败返回 false
     */
    private function acquireLock(string $key, int $ttlSeconds = 30)
    {
        $token = uniqid(gethostname() . '_', true);
        $acquired = Redis::set($key, $token, 'EX', $ttlSeconds, 'NX');
        return $acquired ? $token : false;
    }

    /**
     * 释放 Redis 分布式锁（原子操作，防止误删其他持有者的锁）
     */
    private function releaseLock(string $key, string $token): void
    {
        $script = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end";
        try {
            Redis::eval($script, 1, $key, $token);
        } catch (\Exception $e) {
            Log::warning('Redis lock release failed', ['key' => $key, 'error' => $e->getMessage()]);
        }
    }

    /**
     * 验证链上交易是否真正执行成功（非 REVERT）
     */
    /**
     * @return string 'SUCCESS' | 'REVERT' | 'PENDING'
     */
    private function verifyTxStatus(string $txHash): string
    {
        try {
            $apiUrl = config('blockchain.tron.api_url', 'https://api.shasta.trongrid.io');
            $ch = curl_init($apiUrl . '/wallet/gettransactioninfobyid');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['value' => $txHash]));
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            $resp = curl_exec($ch);
            curl_close($ch);
            $info = json_decode($resp, true);

            if (empty($info) || !isset($info['receipt'])) {
                $this->hy('verifyTxStatus: TX 未确认', ['txHash' => $txHash]);
                return 'PENDING';
            }

            $result = $info['receipt']['result'] ?? '';
            if ($result === 'SUCCESS') {
                return 'SUCCESS';
            }
            $this->hy('verifyTxStatus: TX 非 SUCCESS', ['txHash' => $txHash, 'result' => $result]);
            return 'REVERT';
        } catch (\Exception $e) {
            $this->hy('verifyTxStatus: 查询异常', ['error' => $e->getMessage()]);
            return 'PENDING';
        }
    }

    private function verifyTxOnChain(string $txHash): bool
    {
        return $this->verifyTxStatus($txHash) === 'SUCCESS';
    }

    /**
     * 获取买家的 TRON 钱包地址（合约锁定需要）
     */
    private function resolveBuyerWallet(int $memberId): string
    {
        $user = User::find($memberId);
        if (!$user) return '';

        $wallet = $user->tron_wallet_address ?? $user->wallet_address ?? '';
        if ($wallet) return $wallet;

        $merchantRecord = OtcMerchant::where('user_id', $memberId)->first();
        if ($merchantRecord && $merchantRecord->wallet_address) {
            return $merchantRecord->wallet_address;
        }

        return config('blockchain.tron.platform_address', '');
    }

    /**
     * 创建买USDT订单（会员买）- 根据条件自动撮合承兑商
     * 
     * 流程：Redis 防并发 → DB 事务匹配+创建PENDING订单 → 合约锁定 → 更新为LOCKED
     */
    public function createBuyOrderByConditions(int $memberId, string $usdtAmount, string $cnyAmount, string $payType): EscrowOrder
    {
        $this->hy('>>> createBuyOrderByConditions', [
            'memberId' => $memberId, 'usdt' => $usdtAmount, 'cny' => $cnyAmount, 'payType' => $payType,
        ]);

        // Redis 防并发：同一买家同时只能创建一笔订单
        $buyerLockKey = "escrow:buyer_order_lock:{$memberId}";
        $buyerToken = $this->acquireLock($buyerLockKey, 60);
        if (!$buyerToken) {
            throw new \Exception('您有正在处理的订单请求，请稍后再试');
        }

        try {
            // ======== Step 1: DB事务内完成匹配 + 创建 PENDING 订单 ========
            $orderData = DB::transaction(function () use ($memberId, $usdtAmount, $cnyAmount, $payType) {
                $this->validateAmountRange($usdtAmount);

                $query = MerchantListing::query()
                    ->where('type', MerchantListing::TYPE_SELL)
                    ->where('status', 1)
                    ->where('min_amount', '<=', $usdtAmount)
                    ->where('max_amount', '>=', $usdtAmount)
                    ->where('available_amount', '>=', $usdtAmount)
                    ->whereHas('merchant', function ($q) use ($memberId, $usdtAmount) {
                        $q->where('status', OtcMerchant::STATUS_ACTIVE)
                          ->where('global_switch_status', 1)
                          ->whereNotNull('deposit_tx_hash')
                          ->where('deposit_tx_hash', '!=', '')
                          ->where('deposit_amount', '>=', $usdtAmount)
                          ->where('user_id', '!=', $memberId);
                    });

                if ($payType) {
                    $query->whereRaw('FIND_IN_SET(?, payment_method)', [$payType]);
                }

                $candidates = $query->with('merchant.user')
                    ->select('merchant_listings.*')
                    ->selectSub(
                        EscrowOrder::selectRaw('COUNT(*)')
                            ->whereColumn('escrow_orders.merchant_id', 'merchant_listings.merchant_id')
                            ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED]),
                        'active_order_count'
                    )
                    ->orderBy('active_order_count', 'asc')
                    ->orderBy('price', 'asc')
                    ->orderByRaw('RAND()')
                    ->limit(20)
                    ->get();

                $logFile = storage_path('logs/pplj.log');
                $logLines = [];
                $logLines[] = str_repeat('=', 60);
                $logLines[] = '[C2C-Buy] ' . now()->toDateTimeString() . ' | member=' . $memberId . ' amount=' . $usdtAmount . ' payType=' . ($payType ?? 'any');
                $logLines[] = 'Candidates(' . $candidates->count() . '):';
                foreach ($candidates as $idx => $c) {
                    $logLines[] = "  #{$idx} merchant_id={$c->merchant_id} price={$c->price} active_orders={$c->active_order_count} available={$c->available_amount}";
                }

                $listing = null;
                $matchedMerchantId = null;

                foreach ($candidates as $candidate) {
                    if (!$candidate->hasAvailableAmount($usdtAmount)) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: insufficient available_amount";
                        continue;
                    }

                    $merchantUser = $candidate->merchant ? $candidate->merchant->user : null;
                    if (!$merchantUser || !Cache::has('user-is-online-' . $merchantUser->user_id)) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: offline";
                        continue;
                    }

                    $hasActiveOrder = EscrowOrder::where('merchant_id', $candidate->merchant_id)
                        ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                        ->exists();
                    if ($hasActiveOrder) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: has uncompleted order";
                        continue;
                    }

                    $merchantLockKey = "escrow:merchant_match_lock:{$candidate->merchant_id}";
                    $merchantToken = $this->acquireLock($merchantLockKey, 30);
                    if (!$merchantToken) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: locked by other request";
                        continue;
                    }

                    try {
                        $merchant = OtcMerchant::lockForUpdate()->find($candidate->merchant_id);
                        if (!$merchant) {
                            $this->releaseLock($merchantLockKey, $merchantToken);
                            $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: merchant not found";
                            continue;
                        }

                        $lockedUsdt = EscrowOrder::where('merchant_id', $merchant->id)
                            ->where('order_type', EscrowOrder::TYPE_BUY)
                            ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                            ->sum('usdt_amount');
                        $availableDeposit = bcsub((string)$merchant->deposit_amount, (string)$lockedUsdt, 6);

                        if (bccomp($availableDeposit, $usdtAmount, 6) >= 0) {
                            $listing = MerchantListing::lockForUpdate()->find($candidate->id);
                            if ($listing && $listing->status == 1 && $listing->hasAvailableAmount($usdtAmount)) {
                                $matchedMerchantId = $merchant->id;
                                $logLines[] = "  MATCHED merchant_id={$candidate->merchant_id} price={$candidate->price}";
                                break;
                            }
                            $listing = null;
                            $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: listing unavailable after lock";
                        } else {
                            $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: deposit insufficient (available={$availableDeposit} need={$usdtAmount})";
                        }
                    } catch (\Exception $e) {
                        $this->hy('匹配异常', ['error' => $e->getMessage()]);
                        $logLines[] = "  ERROR merchant_id={$candidate->merchant_id}: " . $e->getMessage();
                    }

                    $this->releaseLock($merchantLockKey, $merchantToken);
                }

                if (!$listing) {
                    $logLines[] = "  RESULT: no match found";
                }
                $logLines[] = '';
                @file_put_contents($logFile, implode("\n", $logLines) . "\n", FILE_APPEND | LOCK_EX);

                if (!$listing) {
                    throw new \Exception('当前条件下暂无可撮合的订单，请调整金额或支付方式稍后重试');
                }

                $cnyAmountByPrice = bcmul($usdtAmount, $listing->price, 2);

                // 创建 PENDING 订单（合约锁定成功后才转 LOCKED）
                $order = EscrowOrder::create([
                    'order_no'    => EscrowOrder::generateOrderNo(),
                    'member_id'   => $memberId,
                    'merchant_id' => $listing->merchant_id,
                    'order_type'  => EscrowOrder::TYPE_BUY,
                    'usdt_amount' => $usdtAmount,
                    'cny_amount'  => $cnyAmountByPrice,
                    'price'       => $listing->price,
                    'pay_type'    => $payType,
                    'status'      => EscrowOrder::STATUS_PENDING,
                ]);

                $listing->available_amount = bcsub($listing->available_amount, $usdtAmount, 6);
                $listing->save();

                $this->hy('PENDING 订单已创建', ['order_id' => $order->id, 'order_no' => $order->order_no]);

                return [
                    'order' => $order,
                    'merchantLockKey' => "escrow:merchant_match_lock:{$matchedMerchantId}",
                    'merchantToken' => $merchantToken ?? null,
                ];
            });

            $order = $orderData['order'];

            // 释放商户匹配锁（DB事务已提交，其他请求查询时能看到这笔新订单）
            if (!empty($orderData['merchantToken'])) {
                $this->releaseLock($orderData['merchantLockKey'], $orderData['merchantToken']);
            }

            // ======== Step 2: 调用合约锁定 USDT（DB 事务外，避免长时间持锁）========
            try {
                $this->lockOrder($order->id);
                $this->hy('合约锁定成功', ['order_id' => $order->id]);
            } catch (\Exception $e) {
                $this->hy('合约锁定失败，取消订单', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                Log::error('Contract lock failed for buy order', [
                    'order_id' => $order->id, 'error' => $e->getMessage(),
                ]);
                try {
                    $this->cancelOrder($order->id, '合约锁定失败: ' . $e->getMessage());
                } catch (\Exception $cancelEx) {
                    Log::error('Failed to cancel order after lock failure', [
                        'order_id' => $order->id, 'error' => $cancelEx->getMessage(),
                    ]);
                }
                throw new \Exception('订单撮合成功但合约锁定失败，订单已自动取消，请重试');
            }

            // 通知撮合引擎（非阻塞，仅通知）
            try { $this->engineService->submitOrder($order); } catch (\Exception $e) {}

            return $order->fresh();

        } finally {
            $this->releaseLock($buyerLockKey, $buyerToken);
        }
    }

    /**
     * 创建卖USDT订单（会员卖）- 根据条件自动撮合承兑商
     *
     * 流程：Redis 防并发 → 冻结会员USDT → DB 事务匹配+创建PENDING订单 → 合约锁定 → 更新为LOCKED
     */
    public function createSellOrderByConditions(int $memberId, string $usdtAmount, string $cnyAmount, string $payType): EscrowOrder
    {
        $this->hy('>>> createSellOrderByConditions', [
            'memberId' => $memberId, 'usdt' => $usdtAmount, 'cny' => $cnyAmount, 'payType' => $payType,
        ]);

        $buyerLockKey = "escrow:buyer_order_lock:{$memberId}";
        $buyerToken = $this->acquireLock($buyerLockKey, 60);
        if (!$buyerToken) {
            throw new \Exception('您有正在处理的订单请求，请稍后再试');
        }

        try {
            $orderData = DB::transaction(function () use ($memberId, $usdtAmount, $cnyAmount, $payType) {
                $this->validateAmountRange($usdtAmount);

                if (!$this->assetService->freezeUsdt($memberId, $usdtAmount)) {
                    throw new \Exception('USDT余额不足');
                }

                // 卖U匹配：承兑商是买方（出CNY收U），不检查 available_amount 和保证金
                $query = MerchantListing::query()
                    ->where('type', MerchantListing::TYPE_BUY)
                    ->where('status', 1)
                    ->where('min_amount', '<=', $usdtAmount)
                    ->where('max_amount', '>=', $usdtAmount)
                    ->whereHas('merchant', function ($q) use ($memberId) {
                        $q->where('status', OtcMerchant::STATUS_ACTIVE)
                          ->where('global_switch_status', 1)
                          ->where('user_id', '!=', $memberId);
                    });

                if ($payType) {
                    $query->whereRaw('FIND_IN_SET(?, payment_method)', [$payType]);
                }

                $candidates = $query->with('merchant.user')
                    ->select('merchant_listings.*')
                    ->selectSub(
                        EscrowOrder::selectRaw('COUNT(*)')
                            ->whereColumn('escrow_orders.merchant_id', 'merchant_listings.merchant_id')
                            ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED]),
                        'active_order_count'
                    )
                    ->orderBy('active_order_count', 'asc')
                    ->orderBy('price', 'desc')
                    ->orderByRaw('RAND()')
                    ->limit(20)
                    ->get();

                $logFile = storage_path('logs/pplj.log');
                $logLines = [];
                $logLines[] = str_repeat('=', 60);
                $logLines[] = '[C2C-Sell] ' . now()->toDateTimeString() . ' | member=' . $memberId . ' amount=' . $usdtAmount . ' payType=' . ($payType ?? 'any');
                $logLines[] = 'Candidates(' . $candidates->count() . '):';
                foreach ($candidates as $idx => $c) {
                    $logLines[] = "  #{$idx} merchant_id={$c->merchant_id} price={$c->price} active_orders={$c->active_order_count} available={$c->available_amount}";
                }

                $listing = null;
                $matchedMerchantId = null;
                $merchantToken = null;

                foreach ($candidates as $candidate) {
                    $merchantUser = $candidate->merchant ? $candidate->merchant->user : null;
                    if (!$merchantUser || !Cache::has('user-is-online-' . $merchantUser->user_id)) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: offline";
                        continue;
                    }

                    $hasActiveOrder = EscrowOrder::where('merchant_id', $candidate->merchant_id)
                        ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                        ->exists();
                    if ($hasActiveOrder) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: has uncompleted order";
                        continue;
                    }

                    $merchantLockKey = "escrow:merchant_match_lock:{$candidate->merchant_id}";
                    $mToken = $this->acquireLock($merchantLockKey, 30);
                    if (!$mToken) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: locked by other request";
                        continue;
                    }

                    try {
                        $merchant = OtcMerchant::lockForUpdate()->find($candidate->merchant_id);
                        if (!$merchant) {
                            $this->releaseLock($merchantLockKey, $mToken);
                            $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: merchant not found";
                            continue;
                        }

                        $listing = MerchantListing::lockForUpdate()->find($candidate->id);
                        if ($listing && $listing->status == 1) {
                            $matchedMerchantId = $merchant->id;
                            $merchantToken = $mToken;
                            $logLines[] = "  MATCHED merchant_id={$candidate->merchant_id} price={$candidate->price}";
                            break;
                        }
                        $listing = null;
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: listing unavailable after lock";
                    } catch (\Exception $e) {
                        $this->hy('匹配异常(卖)', ['error' => $e->getMessage()]);
                        $logLines[] = "  ERROR merchant_id={$candidate->merchant_id}: " . $e->getMessage();
                    }

                    $this->releaseLock($merchantLockKey, $mToken);
                }

                if (!$listing) {
                    $logLines[] = "  RESULT: no match found";
                }
                $logLines[] = '';
                @file_put_contents($logFile, implode("\n", $logLines) . "\n", FILE_APPEND | LOCK_EX);

                if (!$listing) {
                    $this->assetService->unfreezeUsdt($memberId, $usdtAmount);
                    throw new \Exception('当前条件下暂无可撮合的订单，请调整金额或支付方式稍后重试');
                }

                $cnyAmountByPrice = bcmul($usdtAmount, $listing->price, 2);

                $order = EscrowOrder::create([
                    'order_no'    => EscrowOrder::generateOrderNo(),
                    'member_id'   => $memberId,
                    'merchant_id' => $listing->merchant_id,
                    'order_type'  => EscrowOrder::TYPE_SELL,
                    'usdt_amount' => $usdtAmount,
                    'cny_amount'  => $cnyAmountByPrice,
                    'price'       => $listing->price,
                    'pay_type'    => $payType,
                    'status'      => EscrowOrder::STATUS_PENDING,
                ]);

                $this->hy('PENDING 卖单已创建', ['order_id' => $order->id, 'order_no' => $order->order_no]);

                return [
                    'order' => $order,
                    'merchantLockKey' => $matchedMerchantId ? "escrow:merchant_match_lock:{$matchedMerchantId}" : null,
                    'merchantToken' => $merchantToken,
                ];
            });

            $order = $orderData['order'];

            if (!empty($orderData['merchantToken'])) {
                $this->releaseLock($orderData['merchantLockKey'], $orderData['merchantToken']);
            }

            // 合约锁定（卖单也需要锁定承兑商保证金，确保承兑商有足够资金支付法币）
            try {
                $this->lockOrder($order->id);
                $this->hy('合约锁定成功(卖)', ['order_id' => $order->id]);
            } catch (\Exception $e) {
                $this->hy('合约锁定失败(卖)，取消订单', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                Log::error('Contract lock failed for sell order', [
                    'order_id' => $order->id, 'error' => $e->getMessage(),
                ]);
                try {
                    $this->cancelOrder($order->id, '合约锁定失败: ' . $e->getMessage());
                } catch (\Exception $cancelEx) {
                    Log::error('Failed to cancel sell order after lock failure', [
                        'order_id' => $order->id, 'error' => $cancelEx->getMessage(),
                    ]);
                }
                throw new \Exception('订单撮合成功但合约锁定失败，订单已自动取消，请重试');
            }

            try { $this->engineService->submitOrder($order); } catch (\Exception $e) {}

            return $order->fresh();

        } finally {
            $this->releaseLock($buyerLockKey, $buyerToken);
        }
    }

    /**
     * 锁定USDT（调用合约 lockFromMerchantPool）
     * 
     * 将 PENDING 订单转为 LOCKED，同时在链上锁定承兑商保证金池中的 USDT。
     * 如果承兑商尚未在合约中充值保证金（合约余额为0），则：
     *   - 仍然完成 DB 状态锁定（确保业务流程不中断）
     *   - 记录警告日志，提醒需要补充链上保证金
     */
    public function lockOrder(int $orderId): bool
    {
        $this->hy('>>> lockOrder', ['orderId' => $orderId]);
        return DB::transaction(function () use ($orderId) {
            $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);
            $this->hy('lockOrder: 订单信息', [
                'order_no' => $order->order_no,
                'status' => $order->status,
                'merchant_id' => $order->merchant_id,
                'member_id' => $order->member_id,
                'usdt_amount' => $order->usdt_amount,
            ]);

            if (!$order->canTransitionTo(EscrowOrder::STATUS_LOCKED)) {
                $this->hy('lockOrder: 状态不允许锁定', ['status' => $order->status]);
                throw new \Exception('订单状态不允许锁定');
            }

            $merchant = OtcMerchant::findOrFail($order->merchant_id);
            $txHash = null;
            $isForexSell = $order->source === 'forex' && $order->order_type === EscrowOrder::TYPE_SELL;

            $this->hy('lockOrder: 链下模式(DB锁定)', [
                'source' => $order->source,
                'order_type' => $order->order_type,
                'isForexSell' => $isForexSell,
                'usdt_amount' => $order->usdt_amount,
            ]);

            // 外汇卖U锁定：检查是否已由 createSellOrder 扣减过外汇池（防重复扣减）
            if ($isForexSell && $order->forex_platform_id) {
                $alreadyDeducted = DB::table('forex_pool_records')
                    ->where('order_no', $order->order_no)
                    ->where('type', 'sell_lock')
                    ->exists();
                if ($alreadyDeducted) {
                    $this->hy('lockOrder: 外汇卖单池余额已扣减过，跳过', ['order_no' => $order->order_no]);
                } else {
                    $fxPlatform = \App\Models\ForexPlatform::lockForUpdate()->find($order->forex_platform_id);
                    if ($fxPlatform) {
                        $fxPlatform->decrement('pool_balance', $order->usdt_amount);
                        DB::table('forex_pool_records')->insert([
                            'platform_id' => $order->forex_platform_id,
                            'type'        => 'sell_lock',
                            'amount'      => $order->usdt_amount,
                            'tx_hash'     => $txHash,
                            'order_no'    => $order->order_no,
                            'created_at'  => now(),
                            'updated_at'  => now(),
                        ]);
                        $this->hy('lockOrder: 外汇池DB余额已扣减', [
                            'platform_id' => $fxPlatform->id,
                            'deducted' => $order->usdt_amount,
                            'new_pool' => $fxPlatform->fresh()->pool_balance,
                        ]);
                    }
                }
            }

            $orderConfig = $this->configService->getOrderConfig();
            $timeoutMinutes = (int)($orderConfig['auto_cancel_timeout'] ?? $orderConfig['timeout'] ?? 30);
            
            $order->status = EscrowOrder::STATUS_LOCKED;
            $order->chain_tx_hash = $txHash;
            $order->locked_at = now();
            $order->timeout_at = now()->addMinutes($timeoutMinutes);
            $saved = $order->save();

            $this->hy("<<< lockOrder 完成 [链下DB锁定]", ['saved' => $saved]);

            $this->broadcastOrderStatus($order, 'locked');

            // 通知承兑商：订单已匹配
            try {
                $merchant = $order->merchant;
                if ($merchant && $merchant->user_id) {
                    sendOrderNotify($merchant->user_id, 'order_matched', [
                        'order_no' => $order->order_no,
                        'usdt_amount' => $order->usdt_amount,
                        'cny_amount' => $order->cny_amount,
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::error('lockOrder通知异常', ['error' => $e->getMessage()]);
            }

            return $saved;
        });
    }

    /**
     * 确认付款
     * @param int $orderId
     * @param int|null $paidByUserId 执行付款操作的用户ID，不推送给该用户
     */
    public function confirmPaid(int $orderId, ?int $paidByUserId = null): bool
    {
        return DB::transaction(function () use ($orderId, $paidByUserId) {
            $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

            if ($order->status !== EscrowOrder::STATUS_LOCKED) {
                throw new \Exception('订单状态不允许确认付款');
            }

            $orderConfig = $this->configService->getOrderConfig();
            $paidTimeout = (int)($orderConfig['paid_timeout'] ?? 120);

            $order->status = EscrowOrder::STATUS_PAID;
            $order->paid_at = now();
            $order->timeout_at = now()->addMinutes($paidTimeout);
            $result = $order->save();
            
            $this->chatService->sendSystemMessage(
                $orderId,
                '【系统消息】买家已确认付款，请承兑商核实后释放USDT'
            );

            $this->broadcastOrderStatus($order, 'paid', $paidByUserId);

            // 通知承兑商：买家已付款
            try {
                $merchant = $order->merchant;
                if ($merchant && $merchant->user_id) {
                    sendOrderNotify($merchant->user_id, 'buyer_paid', [
                        'order_no' => $order->order_no,
                        'usdt_amount' => $order->usdt_amount,
                        'cny_amount' => $order->cny_amount,
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::error('confirmPaid通知异常', ['error' => $e->getMessage()]);
            }

            $this->notifyForexPlatformIfNeeded($order, 'paid');

            return $result;
        });
    }

    /**
     * 释放USDT（审核通过）
     */
    public function releaseOrder(int $orderId): bool
    {
        $this->hy('>>> releaseOrder', ['orderId' => $orderId]);
        return DB::transaction(function () use ($orderId) {
            $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);
            $this->hy('releaseOrder: 订单信息', [
                'order_no' => $order->order_no,
                'status' => $order->status,
                'type' => $order->order_type,
                'usdt_amount' => $order->usdt_amount,
            ]);

            if (!$order->canRelease()) {
                $this->hy('releaseOrder: 状态不允许释放', ['status' => $order->status]);
                throw new \Exception('订单状态不允许释放');
            }

            $txHash = null;
            $isForex = $order->source === 'forex';
            $isForexBuy = $isForex && $order->order_type === EscrowOrder::TYPE_BUY;

            $this->hy('releaseOrder: 链下模式(DB记账)', [
                'usdt_amount' => $order->usdt_amount,
                'source' => $order->source,
                'isForexBuy' => $isForexBuy,
            ]);

            $feeResult = [
                'fee' => '0',
                'actual_amount' => (string) $order->usdt_amount,
                'fee_rate' => 0,
            ];

            // 外汇买U释放: 需要链上转账（平台钱包 → 外汇平台钱包）
            if ($isForexBuy && !empty($order->forex_wallet)) {
                $this->hy('releaseOrder: 外汇买U - 链上转账到外汇平台钱包', [
                    'to' => $order->forex_wallet,
                    'amount' => $feeResult['actual_amount'],
                ]);
                try {
                    $txHash = $this->blockchain->transferUsdt($order->forex_wallet, $feeResult['actual_amount']);
                    $this->hy('releaseOrder: 外汇买U链上转账完成', ['txHash' => $txHash]);
                } catch (\Exception $transferEx) {
                    $this->recordTransferFailure($order, 'release', $order->forex_wallet, $feeResult['actual_amount'], $transferEx->getMessage());
                    throw new \Exception('外汇买U释放转账失败，已记录待人工处理。' . $transferEx->getMessage());
                }
            }

            // 更新资产
            $isForex = $order->source === 'forex';
            if ($order->order_type === EscrowOrder::TYPE_BUY) {
                // 买U：承兑商保证金减少
                $merchant = \App\Models\Escrow\OtcMerchant::where('id', $order->merchant_id)->first();
                if ($merchant) {
                    $beforeDeposit = (string) $merchant->deposit_amount;
                    $merchant->decrement('deposit_amount', $order->usdt_amount);
                    $afterDeposit = bcsub($beforeDeposit, (string) $order->usdt_amount, 6);
                    $this->logMerchantDeposit(
                        (int) $merchant->user_id, 'ORDER_RELEASE', (string) $order->usdt_amount,
                        $beforeDeposit, $afterDeposit, $order->id,
                        "买U释放(订单#{$order->order_no})"
                    );
                }

                if (!$isForex && $order->member_id > 0) {
                    $this->assetService->addUsdtBalance($order->member_id, $feeResult['actual_amount'],
                        "买U到账(订单#{$order->order_no})", $order->id);
                }
            } else {
                // 卖U：承兑商收U，保证金增加，同步增加卖U挂单库存
                if ($isForex) {
                    $merchant = \App\Models\Escrow\OtcMerchant::where('id', $order->merchant_id)->first();
                    if ($merchant) {
                        $beforeDeposit = (string) $merchant->deposit_amount;
                        $merchant->increment('deposit_amount', $feeResult['actual_amount']);
                        $afterDeposit = bcadd($beforeDeposit, $feeResult['actual_amount'], 6);
                        $this->logMerchantDeposit(
                            (int) $merchant->user_id, 'ORDER_RECEIVE', $feeResult['actual_amount'],
                            $beforeDeposit, $afterDeposit, $order->id,
                            "卖U收入(订单#{$order->order_no})"
                        );
                        $this->syncSellListingAvailable($merchant->id, $feeResult['actual_amount'], 'add',
                            "卖U完成收入(订单#{$order->order_no})");
                    }
                } elseif ($order->member_id > 0) {
                    $this->assetService->unfreezeUsdt($order->member_id, $order->usdt_amount);
                    $this->assetService->deductUsdtBalance($order->member_id, $order->usdt_amount,
                        "卖U扣除(订单#{$order->order_no})", $order->id);
                    $this->assetService->addCnyBalance($order->member_id, (string) $order->cny_amount,
                        "卖U收款(订单#{$order->order_no})", $order->id);
                }
            }

            // ===== 外汇池流水记录 =====
            if ($isForex && $order->forex_platform_id) {
                if ($order->order_type === EscrowOrder::TYPE_BUY) {
                    // 买U释放: USDT从承兑商池→外汇池地址(链上已转), DB pool_balance需增加
                    $fxPlatform = \App\Models\ForexPlatform::lockForUpdate()->find($order->forex_platform_id);
                    if ($fxPlatform) {
                        $fxPlatform->increment('pool_balance', $feeResult['actual_amount']);
                        $this->hy('releaseOrder: 外汇池DB余额已增加(买U到账)', [
                            'platform_id' => $fxPlatform->id,
                            'added' => $feeResult['actual_amount'],
                            'new_pool' => $fxPlatform->fresh()->pool_balance,
                        ]);
                    }
                    DB::table('forex_pool_records')->insert([
                        'platform_id' => $order->forex_platform_id,
                        'type'        => 'buy_receive',
                        'amount'      => $feeResult['actual_amount'],
                        'tx_hash'     => $txHash,
                        'order_no'    => $order->order_no,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                } else {
                    // 卖U释放: USDT从外汇池→承兑商(DB记账), 锁定时已扣pool_balance, 记录流水
                    DB::table('forex_pool_records')->insert([
                        'platform_id' => $order->forex_platform_id,
                        'type'        => 'sell_release',
                        'amount'      => $feeResult['actual_amount'],
                        'tx_hash'     => $txHash,
                        'order_no'    => $order->order_no,
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                }
            }

            // ===== 新版价差利润分配 =====
            try {
                $this->distributeSpreadProfit($order);
            } catch (\Exception $e) {
                Log::error('价差利润分配异常(非致命)', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
            }

            $order->status = EscrowOrder::STATUS_COMPLETED;
            $order->chain_tx_hash = $txHash;
            $order->fee = $feeResult['fee'];
            $order->actual_amount = $feeResult['actual_amount'];
            $order->completed_at = now();
            $result = $order->save();

            $this->chatService->sendSystemMessage(
                $orderId,
                '【系统消息】订单已完成，USDT已释放。'
            );
            
            $this->hy('<<< releaseOrder 完成 [链下DB记账]', ['saved' => $result]);

            $this->broadcastOrderStatus($order, 'completed');

            if ($order->member_id > 0) {
                $this->broadcastBalance((int)$order->member_id, 'order_completed', (string)$order->usdt_amount);
            }
            $isBuyOrder = $order->order_type === EscrowOrder::TYPE_BUY;
            $depositDetail = $isBuyOrder
                ? "买U释放 -{$order->usdt_amount}U(订单#{$order->order_no})"
                : "卖U收入 +{$feeResult['actual_amount']}U(订单#{$order->order_no})";
            $this->broadcastDepositChange($order->merchant_id, 'order_completed', (string)$order->usdt_amount, $depositDetail);

            $this->notifyForexPlatformIfNeeded($order, 'completed');

            return $result;
        });
    }

    /**
     * 取消订单
     */
    public function cancelOrder(int $orderId, string $reason = ''): bool
    {
        $this->hy('>>> cancelOrder', ['orderId' => $orderId, 'reason' => $reason]);
        return DB::transaction(function () use ($orderId, $reason) {
            $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

            if (!$order->canCancel()) {
                $this->hy('cancelOrder: 状态不允许取消', ['status' => $order->status]);
                throw new \Exception('订单状态不允许取消');
            }

            if ($order->status === EscrowOrder::STATUS_LOCKED) {
                $this->hy('cancelOrder: 链下模式，跳过合约取消，仅DB回退');
            }

            // 退还资产
            if ($order->order_type === EscrowOrder::TYPE_SELL) {
                if ($order->source === 'forex' && $order->forex_platform_id) {
                    // 外汇卖单：退回外汇池余额
                    $platform = \App\Models\ForexPlatform::lockForUpdate()->find($order->forex_platform_id);
                    if ($platform) {
                        $platform->increment('pool_balance', $order->usdt_amount);
                        DB::table('forex_pool_records')->insert([
                            'platform_id' => $order->forex_platform_id,
                            'type'        => 'sell_cancel',
                            'amount'      => $order->usdt_amount,
                            'tx_hash'     => $order->chain_tx_hash,
                            'order_no'    => $order->order_no,
                            'created_at'  => now(),
                            'updated_at'  => now(),
                        ]);
                        $this->hy('cancelOrder: 外汇池余额已退回', [
                            'platform_id' => $platform->id,
                            'refund' => $order->usdt_amount,
                            'new_pool' => $platform->fresh()->pool_balance,
                        ]);
                    }
                } elseif ($order->member_id > 0) {
                    // C2C卖单：解冻会员USDT
                    $this->assetService->unfreezeUsdt($order->member_id, $order->usdt_amount, $order->id);
                }
            }

            // 退还挂单数量：只退还卖U挂单（TYPE_SELL），买U挂单不扣减所以不需退还
            $listingType = $order->order_type === EscrowOrder::TYPE_BUY
                ? MerchantListing::TYPE_SELL
                : MerchantListing::TYPE_BUY;

            if ($listingType === MerchantListing::TYPE_SELL) {
                $listing = null;
                if ($order->match_listing_id) {
                    $listing = MerchantListing::find($order->match_listing_id);
                }
                if (!$listing) {
                    $listing = MerchantListing::where('merchant_id', $order->merchant_id)
                        ->where('type', $listingType)
                        ->whereRaw('FIND_IN_SET(?, payment_method)', [$order->pay_type])
                        ->first();
                    if (!$listing) {
                        $listing = MerchantListing::where('merchant_id', $order->merchant_id)
                            ->where('type', $listingType)
                            ->first();
                    }
                }
                if ($listing) {
                    $listing->available_amount = bcadd($listing->available_amount, $order->usdt_amount, 6);
                    $listing->save();
                    $this->hy('cancelOrder: 卖U挂单余额已退还', [
                        'listing_id' => $listing->id,
                        'refund' => $order->usdt_amount,
                        'new_available' => $listing->available_amount,
                    ]);
                } else {
                    \Log::warning("cancelOrder: 未找到对应卖U挂单", [
                        'order_id' => $order->id,
                        'merchant_id' => $order->merchant_id,
                    ]);
                }
            } else {
                $this->hy('cancelOrder: 买U挂单不退还available_amount');
            }

            // 从撮合引擎取消（非关键，失败不影响DB取消）
            try { $this->engineService->cancelOrder($order->id); } catch (\Throwable $e) {
                \Log::warning("cancelOrder: engineService失败(非致命)", ['error' => $e->getMessage()]);
            }

            $order->status = EscrowOrder::STATUS_CANCELLED;
            $order->cancelled_at = now();
            $result = $order->save();
            
            $this->hy('cancelOrder: 订单已取消', [
                'order_id' => $order->id,
                'listing_returned' => isset($listing) && $listing ? $listing->id : null,
                'reason' => $reason,
            ]);

            try {
                $this->chatService->sendSystemMessage(
                    $orderId,
                    '【系统消息】订单已取消' . ($reason ? "（原因：{$reason}）" : '')
                );
            } catch (\Throwable $e) {}

            try { $this->broadcastOrderStatus($order, 'cancelled'); } catch (\Throwable $e) {}
            try {
                $this->broadcastDepositChange($order->merchant_id, 'order_cancelled', (string)$order->usdt_amount,
                    "订单取消(#{$order->order_no})");
            } catch (\Throwable $e) {}

            $this->notifyForexPlatformIfNeeded($order, 'cancelled');

            return $result;
        });
    }

    /**
     * 发起仲裁
     */
    public function startArbitration(int $orderId, ?string $reason = null): bool
    {
        return DB::transaction(function () use ($orderId, $reason) {
            $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

            if (!$order->canArbitrate()) {
                throw new \Exception('订单状态不允许发起仲裁');
            }

            $order->status = EscrowOrder::STATUS_ARBITRATING;
            if ($reason) {
                $order->arbitration_reason = $reason;
            }
            $result = $order->save();

            $message = $reason
                ? "【系统消息】订单已进入仲裁：{$reason}。客服将尽快处理。"
                : '【系统消息】订单已进入仲裁，客服将尽快处理。请双方保持沟通并提供相关凭证。';
            $this->chatService->sendSystemMessage($orderId, $message);

            $this->broadcastOrderStatus($order, 'arbitrating');

            return $result;
        });
    }

    /**
     * 执行仲裁
     */
    public function executeArbitration(int $orderId, bool $releaseToMerchant): bool
    {
        $this->hy('>>> executeArbitration', ['orderId' => $orderId, 'releaseToMerchant' => $releaseToMerchant]);
        return DB::transaction(function () use ($orderId, $releaseToMerchant) {
            $order = EscrowOrder::lockForUpdate()->findOrFail($orderId);

            if ($order->status !== EscrowOrder::STATUS_ARBITRATING) {
                $this->hy('executeArbitration: 状态不允许', ['status' => $order->status]);
                throw new \Exception('订单状态不允许执行仲裁');
            }

            $isForex = $order->source === 'forex';
            $isBuy = $order->order_type === EscrowOrder::TYPE_BUY;
            $txHash = null;

            $feeResult = [
                'fee' => '0',
                'actual_amount' => (string) $order->usdt_amount,
                'fee_rate' => 0,
            ];

            $this->hy('executeArbitration: 链下模式(DB仲裁)', [
                'isForex' => $isForex, 'isBuy' => $isBuy,
                'releaseToMerchant' => $releaseToMerchant,
                'usdt_amount' => $order->usdt_amount,
            ]);

            if ($releaseToMerchant) {
                if ($isBuy) {
                    $this->hy('executeArbitration: 买U-承兑商胜，保证金不变');
                    // 买U匹配的是SELL挂单，退还available_amount
                    $listing = null;
                    if ($order->match_listing_id) {
                        $listing = \App\Models\Escrow\MerchantListing::find($order->match_listing_id);
                    }
                    if ($listing && $listing->type === \App\Models\Escrow\MerchantListing::TYPE_SELL) {
                        $listing->available_amount = bcadd($listing->available_amount, $order->usdt_amount, 6);
                        $listing->save();
                        $this->hy('executeArbitration: 卖U挂单余额已退还', [
                            'listing_id' => $listing->id,
                            'refund' => $order->usdt_amount,
                            'new_available' => $listing->available_amount,
                        ]);
                    }
                } else {
                    if ($isForex) {
                        $merchant = \App\Models\Escrow\OtcMerchant::find($order->merchant_id);
                        if ($merchant) {
                            $beforeDep = (string) $merchant->deposit_amount;
                            $merchant->increment('deposit_amount', $feeResult['actual_amount']);
                            $this->logMerchantDeposit(
                                (int) $merchant->user_id, 'ORDER_RECEIVE', $feeResult['actual_amount'],
                                $beforeDep, bcadd($beforeDep, $feeResult['actual_amount'], 6),
                                $order->id, "仲裁-卖U收入(订单#{$order->order_no})"
                            );
                            $this->syncSellListingAvailable($merchant->id, $feeResult['actual_amount'], 'add',
                                "仲裁-卖U收入(订单#{$order->order_no})");
                        }
                        DB::table('forex_pool_records')->insert([
                            'platform_id' => $order->forex_platform_id,
                            'type'        => 'arbitration_sell',
                            'amount'      => $feeResult['actual_amount'],
                            'tx_hash'     => null,
                            'order_no'    => $order->order_no,
                            'created_at'  => now(),
                            'updated_at'  => now(),
                        ]);
                    } else {
                        $this->assetService->unfreezeUsdt($order->member_id, $order->usdt_amount, $order->id);
                        $this->assetService->deductUsdtBalance($order->member_id, $order->usdt_amount, '仲裁扣除', $order->id);
                    }
                }
            } else {
                if ($isBuy) {
                    $merchant = \App\Models\Escrow\OtcMerchant::find($order->merchant_id);
                    if ($merchant) {
                        $beforeDep = (string) $merchant->deposit_amount;
                        $merchant->decrement('deposit_amount', $order->usdt_amount);
                        $this->logMerchantDeposit(
                            (int) $merchant->user_id, 'ORDER_RELEASE', (string) $order->usdt_amount,
                            $beforeDep, bcsub($beforeDep, (string) $order->usdt_amount, 6),
                            $order->id, "仲裁-买U释放(订单#{$order->order_no})"
                        );
                    }

                    if (!$isForex && $order->member_id > 0) {
                        $this->assetService->addUsdtBalance($order->member_id, $feeResult['actual_amount'], '仲裁退还', $order->id);
                    }
                    if ($isForex && $order->forex_platform_id) {
                        // 外汇买U买家胜: 链上转账到外汇平台钱包
                        if (!empty($order->forex_wallet)) {
                            $txHash = $this->safeDirectTransfer($order->forex_wallet, $feeResult['actual_amount'], $order);
                        }
                        $fxPlatform = \App\Models\ForexPlatform::lockForUpdate()->find($order->forex_platform_id);
                        if ($fxPlatform) {
                            $fxPlatform->increment('pool_balance', $feeResult['actual_amount']);
                        }
                        DB::table('forex_pool_records')->insert([
                            'platform_id' => $order->forex_platform_id,
                            'type'        => 'arbitration_buy',
                            'amount'      => $feeResult['actual_amount'],
                            'tx_hash'     => $txHash,
                            'order_no'    => $order->order_no,
                            'created_at'  => now(),
                            'updated_at'  => now(),
                        ]);
                    }
                } else {
                    if ($isForex) {
                        $platform = \App\Models\ForexPlatform::lockForUpdate()->find($order->forex_platform_id);
                        if ($platform) {
                            $platform->increment('pool_balance', $order->usdt_amount);
                            DB::table('forex_pool_records')->insert([
                                'platform_id' => $order->forex_platform_id,
                                'type'        => 'arbitration_refund',
                                'amount'      => $order->usdt_amount,
                                'tx_hash'     => null,
                                'order_no'    => $order->order_no,
                                'created_at'  => now(),
                                'updated_at'  => now(),
                            ]);
                            $this->hy('executeArbitration: 卖U-外汇胜，池余额全额退回', [
                                'refund' => $order->usdt_amount,
                            ]);
                        }
                    } else {
                        $this->assetService->unfreezeUsdt($order->member_id, $order->usdt_amount, $order->id);
                    }
                }
            }

            $order->status = $releaseToMerchant && $isBuy
                ? EscrowOrder::STATUS_CANCELLED
                : EscrowOrder::STATUS_COMPLETED;
            $order->is_arbitrated = true;
            $order->chain_tx_hash = $txHash;
            $order->fee = '0';
            $order->actual_amount = (string) $order->usdt_amount;
            $order->completed_at = now();
            $result = $order->save();

            $winner = $releaseToMerchant ? '承兑商' : ($isForex ? '外汇平台' : '买家');
            $this->chatService->sendSystemMessage(
                $orderId,
                "【系统消息】仲裁已执行，判定{$winner}胜诉。"
            );

            $this->hy('<<< executeArbitration 完成 [链下DB模式]', [
                'status' => $order->status,
            ]);

            try {
                $this->broadcastDepositChange($order->merchant_id, 'arbitration', (string)$order->usdt_amount,
                    "仲裁结果-{$winner}胜诉(订单#{$order->order_no})");
                if (!$isBuy && !$releaseToMerchant && $order->member_id > 0) {
                    $this->broadcastBalance((int)$order->member_id, 'arbitration', (string)$order->usdt_amount);
                }
            } catch (\Throwable $e) {}

            $arbitrationEvent = $order->status === EscrowOrder::STATUS_COMPLETED ? 'completed' : 'cancelled';
            $this->notifyForexPlatformIfNeeded($order, $arbitrationEvent);

            return $result;
        });
    }

    /**
     * 安全直接转账（不重复，失败时记录到 transfer_failures 表）
     */
    private function safeDirectTransfer(string $toAddress, $amount, ?EscrowOrder $order = null): ?string
    {
        if (empty($toAddress)) return null;
        try {
            $txHash = $this->blockchain->transferUsdt($toAddress, $amount);
            $this->hy('safeDirectTransfer: 完成', ['to' => $toAddress, 'amount' => $amount, 'txHash' => $txHash]);
            return $txHash;
        } catch (\Exception $e) {
            $this->hy('safeDirectTransfer: 失败', ['to' => $toAddress, 'error' => $e->getMessage()]);
            if ($order) {
                $this->recordTransferFailure($order, 'arbitration', $toAddress, $amount, $e->getMessage());
            }
            throw new \Exception("转账失败，已记录待人工处理。{$e->getMessage()}");
        }
    }

    /**
     * 记录转账失败到 transfer_failures 表
     */
    private function recordTransferFailure(EscrowOrder $order, string $scene, string $toAddress, $amount, string $error): void
    {
        try {
            \App\Models\TransferFailure::create([
                'order_id'      => $order->id,
                'order_no'      => $order->order_no,
                'scene'         => $scene,
                'to_address'    => $toAddress,
                'amount'        => $amount,
                'error_message' => $error,
                'status'        => 'pending',
            ]);
            Log::error("TransferFailure recorded", [
                'order_id' => $order->id, 'scene' => $scene,
                'to' => $toAddress, 'amount' => $amount, 'error' => $error,
            ]);
        } catch (\Exception $e) {
            Log::critical("Failed to record TransferFailure!", [
                'order_id' => $order->id, 'original_error' => $error,
                'record_error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 处理超时订单（定时任务调用）
     */
    public function handleTimeoutOrders(): int
    {
        $orderIds = EscrowOrder::where('status', EscrowOrder::STATUS_LOCKED)
            ->where('timeout_at', '<=', now())
            ->pluck('id')
            ->toArray();

        if (empty($orderIds)) {
            return 0;
        }

        \Log::info('handleTimeoutOrders: 发现超时订单', ['ids' => $orderIds]);

        $cancelledCount = 0;
        foreach ($orderIds as $id) {
            try {
                if ($this->cancelTimeoutOrder($id)) {
                    $cancelledCount++;
                }
            } catch (\Exception $e) {
                \Log::error("Failed to cancel timeout order: {$id}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $cancelledCount;
    }

    /**
     * 超时取消订单（带风控、通知、审计日志）
     * 幂等：lockForUpdate + 状态二次校验，避免重复取消
     */
    public function cancelTimeoutOrder(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId) {
            $order = EscrowOrder::lockForUpdate()->find($orderId);

            if (!$order) {
                return false;
            }

            if ($order->status !== EscrowOrder::STATUS_LOCKED || !$order->isTimeout()) {
                return false;
            }

            $memberId = (int)$order->member_id;
            $merchantId = (int)$order->merchant_id;
            $timeoutAt = (string)$order->timeout_at;

            $this->cancelOrder($orderId, '超时未付款，系统自动取消');

            try {
                $this->chatService->sendSystemMessage(
                    $orderId,
                    '【系统消息】订单已因超时未付款被系统自动取消，冻结资产已退还。若已付款请立即发起申诉并上传凭证。'
                );
            } catch (\Exception $e) {
                \Log::warning("cancelTimeoutOrder: 发送系统消息失败", ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }

            try {
                $this->auditLogService->logOrderAction($memberId, 'order_timeout_cancel', $orderId, ['timeout_at' => $timeoutAt]);
                $this->auditLogService->logOrderAction($merchantId, 'order_timeout_cancel', $orderId, ['timeout_at' => $timeoutAt]);
            } catch (\Exception $e) {
                \Log::warning("cancelTimeoutOrder: 审计日志写入失败", ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }

            try {
                $this->applyTimeoutRiskControl($memberId);
            } catch (\Exception $e) {
                \Log::warning("cancelTimeoutOrder: 风控处理失败", ['order_id' => $orderId, 'error' => $e->getMessage()]);
            }

            \Log::info('cancelTimeoutOrder: 超时自动取消成功', [
                'order_id' => $orderId,
                'member_id' => $memberId,
                'merchant_id' => $merchantId,
            ]);

            return true;
        });
    }

    /**
     * 处理已付款超时订单 → 自动转仲裁
     * 状态2(已付款) 超过 paid_timeout 分钟未放币，自动转仲裁
     */
    public function handlePaidTimeoutOrders(): int
    {
        $orderIds = EscrowOrder::where('status', EscrowOrder::STATUS_PAID)
            ->whereNotNull('timeout_at')
            ->where('timeout_at', '<=', now())
            ->pluck('id')
            ->toArray();

        if (empty($orderIds)) {
            return 0;
        }

        \Log::info('handlePaidTimeoutOrders: 发现已付款超时订单', ['ids' => $orderIds]);

        $arbitratedCount = 0;
        foreach ($orderIds as $id) {
            try {
                if ($this->arbitratePaidTimeoutOrder($id)) {
                    $arbitratedCount++;
                }
            } catch (\Exception $e) {
                \Log::error("handlePaidTimeoutOrders: 转仲裁失败 order={$id}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $arbitratedCount;
    }

    /**
     * 已付款超时 → 自动转仲裁（幂等）
     */
    public function arbitratePaidTimeoutOrder(int $orderId): bool
    {
        return DB::transaction(function () use ($orderId) {
            $order = EscrowOrder::lockForUpdate()->find($orderId);

            if (!$order || $order->status !== EscrowOrder::STATUS_PAID) {
                return false;
            }

            if (!$order->timeout_at || !now()->gte($order->timeout_at)) {
                return false;
            }

            $order->status = EscrowOrder::STATUS_ARBITRATING;
            $order->is_arbitrated = true;
            $order->arbitration_reason = '系统自动仲裁：已付款超时未放币';
            $order->save();

            try {
                $this->chatService->sendSystemMessage(
                    $orderId,
                    '【系统消息】订单已付款超时，承兑商未在规定时间内放币，系统已自动转入仲裁，客服将尽快处理。'
                );
            } catch (\Exception $e) {
                \Log::warning("arbitratePaidTimeoutOrder: 发送系统消息失败", ['order_id' => $orderId]);
            }

            try {
                $memberId = (int)$order->member_id;
                $merchantId = (int)$order->merchant_id;
                $this->auditLogService->logOrderAction($memberId, 'order_paid_timeout_arbitrate', $orderId, [
                    'paid_at' => (string)$order->paid_at,
                    'timeout_at' => (string)$order->timeout_at,
                ]);
                $this->auditLogService->logOrderAction($merchantId, 'order_paid_timeout_arbitrate', $orderId, [
                    'paid_at' => (string)$order->paid_at,
                    'timeout_at' => (string)$order->timeout_at,
                ]);
            } catch (\Exception $e) {
                \Log::warning("arbitratePaidTimeoutOrder: 审计日志写入失败", ['order_id' => $orderId]);
            }

            $this->broadcastOrderStatus($order, 'arbitrating');

            \Log::info('arbitratePaidTimeoutOrder: 超时自动转仲裁成功', [
                'order_id' => $orderId,
                'member_id' => $order->member_id,
                'merchant_id' => $order->merchant_id,
            ]);

            return true;
        });
    }

    /**
     * 超时风控：按配置统计窗口内超时次数，达到阈值则冻结交易
     */
    protected function applyTimeoutRiskControl(int $memberId): void
    {
        $cfg = $this->configService->getOrderConfig();
        $threshold = (int)($cfg['timeout_risk_threshold'] ?? 3);
        $windowHours = (int)($cfg['timeout_risk_window_hours'] ?? 24);
        $freezeHours = (int)($cfg['timeout_risk_freeze_hours'] ?? 24);

        $windowStart = now()->subHours($windowHours);

        $countInWindow = DB::table('escrow_audit_logs')
            ->where('user_id', $memberId)
            ->where('action', 'order_timeout_cancel')
            ->where('created_at', '>=', $windowStart)
            ->count();

        DB::table('users')
            ->where('user_id', $memberId)
            ->update([
                'otc_timeout_count' => $countInWindow,
                'otc_timeout_last_at' => now(),
            ]);

        if ($countInWindow >= $threshold) {
            // 冻结交易：沿用 users.trade_status=0（已有字段）
            DB::table('users')
                ->where('user_id', $memberId)
                ->update([
                    'trade_status' => 0,
                    'otc_trade_frozen_until' => now()->addHours($freezeHours),
                ]);

            $this->auditLogService->log(
                $memberId,
                'order_timeout_risk_freeze',
                'user',
                $memberId,
                [
                    'count_in_window' => $countInWindow,
                    'threshold' => $threshold,
                    'window_hours' => $windowHours,
                    'freeze_hours' => $freezeHours,
                ]
            );
        }
    }
}
