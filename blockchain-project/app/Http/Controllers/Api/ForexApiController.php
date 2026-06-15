<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;
use App\Models\ForexPlatform;
use App\Services\Blockchain\BlockchainServiceFactory;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use App\Services\ConfigService;
use App\Services\Escrow\RateConfigService;

class ForexApiController extends Controller
{
    protected EscrowOrderService $orderService;
    protected ConfigService $configService;
    protected RateConfigService $rateConfigService;

    public function __construct(EscrowOrderService $orderService, ConfigService $configService, RateConfigService $rateConfigService)
    {
        $this->orderService = $orderService;
        $this->configService = $configService;
        $this->rateConfigService = $rateConfigService;
    }

    private function hy(string $msg, array $data = []): void
    {
        $time = date('Y-m-d H:i:s');
        $line = "[{$time}] [ForexAPI] {$msg}";
        if ($data) {
            $line .= ' | ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $line .= "\n";
        @file_put_contents(storage_path('logs/hy.log'), $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * 验证外汇平台签名，返回 platform 或 null
     */
    private function authenticate(Request $request): ?ForexPlatform
    {
        $appId     = $request->header('X-App-Id') ?: $request->input('appid');
        $sign      = $request->header('X-Sign') ?: $request->input('sign');
        $timestamp = $request->header('X-Timestamp') ?: $request->input('timestamp');

        $this->hy('authenticate', [
            'appId' => $appId,
            'hasSign' => !empty($sign),
            'ts' => $timestamp,
            'method' => $request->method(),
            'content_type' => $request->header('Content-Type'),
            'all_input_keys' => array_keys($request->all()),
            'raw_body_len' => strlen($request->getContent()),
        ]);

        if (!$appId || !$sign || !$timestamp) {
            $this->hy('auth FAIL: missing fields', [
                'hasAppId' => !empty($appId),
                'hasSign' => !empty($sign),
                'hasTimestamp' => !empty($timestamp),
            ]);
            return null;
        }

        $platform = ForexPlatform::where('appid', $appId)->where('status', 1)->first();
        if (!$platform) {
            $this->hy('platform not found or disabled', ['appId' => $appId]);
            return null;
        }

        if (abs(time() - (int)$timestamp) > 300) {
            $this->hy('timestamp expired', ['ts' => $timestamp, 'now' => time(), 'diff' => abs(time() - (int)$timestamp)]);
            return null;
        }

        // IP 白名单检查
        $ipWhitelist = $platform->ip_whitelist ?? [];
        if (!empty($ipWhitelist)) {
            $clientIp = $request->ip();
            if (!in_array($clientIp, $ipWhitelist)) {
                $this->hy('IP not in whitelist', ['ip' => $clientIp, 'whitelist' => $ipWhitelist]);
                return null;
            }
        }

        // 签名验证: sort params + secret + timestamp -> md5
        $params = $request->except(['sign']);
        ksort($params);
        $str = http_build_query($params) . $platform->secret . $timestamp;
        $expectedSign = md5($str);

        $this->hy('sign verify', [
            'params_keys' => array_keys($params),
            'query_str' => $str,
            'expected' => $expectedSign,
            'got' => $sign,
            'match' => hash_equals($expectedSign, $sign),
        ]);

        if (!hash_equals($expectedSign, $sign)) {
            return null;
        }

        return $platform;
    }

    private function err(string $msg, int $code = 400): JsonResponse
    {
        return response()->json(['code' => $code, 'message' => $msg, 'data' => null]);
    }

    private function ok($data = null, string $msg = 'success'): JsonResponse
    {
        return response()->json(['code' => 0, 'message' => $msg, 'data' => $data]);
    }

    // Redis 锁
    private function acquireLock(string $key, int $ttl = 30)
    {
        $token = uniqid(gethostname() . '_', true);
        return Redis::set($key, $token, 'EX', $ttl, 'NX') ? $token : false;
    }

    private function releaseLock(string $key, string $token): void
    {
        $script = "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end";
        try { Redis::eval($script, 1, $key, $token); } catch (\Exception $e) {}
    }

    /**
     * 生成收银台token（HMAC签名，URL-safe base64，24h有效）
     */
    private function generateCashierToken(int $orderId): string
    {
        $payload = $orderId . '|' . (time() + 86400);
        $sig = hash_hmac('sha256', $payload, config('app.key'));
        $raw = base64_encode($payload . '|' . $sig);
        return rtrim(strtr($raw, '+/', '-_'), '=');
    }

    private function parseCashierToken(string $token): ?int
    {
        $token = strtr($token, '-_', '+/');
        $pad = strlen($token) % 4;
        if ($pad) $token .= str_repeat('=', 4 - $pad);
        $decoded = base64_decode($token, true);
        if (!$decoded) return null;
        $parts = explode('|', $decoded);
        if (count($parts) !== 3) return null;
        [$orderId, $expires, $sig] = $parts;
        if (time() > (int)$expires) return null;
        $expected = hash_hmac('sha256', $orderId . '|' . $expires, config('app.key'));
        if (!hash_equals($expected, $sig)) return null;
        return (int)$orderId;
    }

    private function getCashierUrl(int $orderId): string
    {
        $token = $this->generateCashierToken($orderId);
        $frontendUrl = config('app.frontend_url') ?: config('app.url');
        if (!$frontendUrl) {
            $host = request()->getHost();
            $scheme = request()->getScheme();
            $frontendUrl = "{$scheme}://{$host}";
        }
        $baseUrl = rtrim($frontendUrl, '/');
        return $baseUrl . '/cashier/' . $token;
    }

    /**
     * 外汇平台创建买U订单（会员买USDT，付法币给承兑商，承兑商的U -> 外汇平台钱包）
     * POST /api/forex/order/buy
     */
    public function createBuyOrder(Request $request): JsonResponse
    {
        $platform = $this->authenticate($request);
        if (!$platform) {
            return $this->err('签名验证失败', 401);
        }

        $v = Validator::make($request->all(), [
            'forex_order_id'  => 'required|string|max:64',
            'usdt_amount'     => 'required|numeric|min:1',
            'pay_method'      => 'required|in:wechat,alipay,bank',
            'buyer_name'      => 'nullable|string|max:64',
        ]);
        if ($v->fails()) {
            return $this->err($v->errors()->first());
        }

        // 检查外汇订单号是否重复
        if (EscrowOrder::where('forex_order_id', $request->forex_order_id)->exists()) {
            return $this->err('外汇订单号重复');
        }

        $usdtAmount = $request->usdt_amount;
        $payType = $request->pay_method;

        // 防并发锁：同一外汇平台同一订单号
        $lockKey = "forex:buy_lock:{$platform->id}:{$request->forex_order_id}";
        $lockToken = $this->acquireLock($lockKey, 60);
        if (!$lockToken) {
            return $this->err('请求处理中，请勿重复提交');
        }

        try {
            $this->hy('createBuyOrder', [
                'platform' => $platform->id,
                'forex_order_id' => $request->forex_order_id,
                'usdt' => $usdtAmount,
                'payType' => $payType,
            ]);

            // 匹配承兑商（卖U挂单 = 承兑商 TYPE_SELL，会员买入方向）
            $orderData = DB::transaction(function () use ($platform, $usdtAmount, $payType, $request) {
                $query = MerchantListing::query()
                    ->where('type', MerchantListing::TYPE_SELL)
                    ->where('status', 1)
                    ->where('available_amount', '>=', $usdtAmount)
                    ->where('min_amount', '<=', $usdtAmount)
                    ->where('max_amount', '>=', $usdtAmount)
                    ->whereHas('merchant', function ($q) use ($usdtAmount) {
                        $q->where('status', OtcMerchant::STATUS_ACTIVE)
                          ->where('global_switch_status', 1)
                          ->whereNotNull('deposit_tx_hash')
                          ->where('deposit_tx_hash', '!=', '')
                          ->where('deposit_amount', '>=', $usdtAmount);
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
                $logLines[] = '[ForexBuy] ' . now()->toDateTimeString() . ' | amount=' . $usdtAmount . ' payType=' . ($payType ?? 'any');
                $logLines[] = 'Candidates(' . $candidates->count() . '):';
                foreach ($candidates as $idx => $c) {
                    $logLines[] = "  #{$idx} merchant_id={$c->merchant_id} price={$c->price} active_orders={$c->active_order_count} available={$c->available_amount}";
                }

                $listing = null;
                $merchantToken = null;
                $matchedMerchantId = null;

                foreach ($candidates as $candidate) {
                    if (!$candidate->hasAvailableAmount($usdtAmount)) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: insufficient available_amount";
                        continue;
                    }

                    $merchantUser = $candidate->merchant ? $candidate->merchant->user : null;
                    if (!$merchantUser || !Cache::has('user-is-online-' . $merchantUser->user_id)) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: offline (uid=" . ($merchantUser ? $merchantUser->user_id : 'null') . ")";
                        continue;
                    }

                    $hasActiveOrder = EscrowOrder::where('merchant_id', $candidate->merchant_id)
                        ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                        ->exists();
                    if ($hasActiveOrder) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: has uncompleted order";
                        continue;
                    }

                    $merchantUserId = $merchantUser->user_id;
                    $payTypeForQuery = $payType === 'bank' ? 'bank_card' : $payType;
                    $hasPayMethod = DB::table('user_payments')
                        ->where('user_id', $merchantUserId)
                        ->where('pay_type', $payTypeForQuery)
                        ->where('status', 1)
                        ->exists();
                    if (!$hasPayMethod) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: no pay method {$payTypeForQuery}";
                        continue;
                    }

                    $mLockKey = "escrow:merchant_match_lock:{$candidate->merchant_id}";
                    $mToken = $this->acquireLock($mLockKey, 30);
                    if (!$mToken) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: locked by other request";
                        continue;
                    }

                    try {
                        $merchant = OtcMerchant::lockForUpdate()->find($candidate->merchant_id);
                        if (!$merchant) {
                            $this->releaseLock($mLockKey, $mToken);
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
                                $merchantToken = $mToken;
                                $logLines[] = "  MATCHED merchant_id={$candidate->merchant_id} price={$candidate->price}";
                                break;
                            }
                            $listing = null;
                            $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: listing unavailable after lock";
                        } else {
                            $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: deposit insufficient (available={$availableDeposit} need={$usdtAmount})";
                        }
                    } catch (\Exception $e) {
                        $this->hy('match error', ['error' => $e->getMessage()]);
                        $logLines[] = "  ERROR merchant_id={$candidate->merchant_id}: " . $e->getMessage();
                    }

                    $this->releaseLock($mLockKey, $mToken);
                }

                if (!$listing) {
                    $logLines[] = "  RESULT: no match found";
                }
                $logLines[] = '';
                @file_put_contents($logFile, implode("\n", $logLines) . "\n", FILE_APPEND | LOCK_EX);

                if (!$listing) {
                    throw new \Exception('暂无可匹配的承兑商');
                }

                // 使用系统买U汇率（含价差浮动），确保利润为正
                $rateConfig = $this->rateConfigService->getCurrentRate();
                $buyPrice = (string) $rateConfig['buy_rate'];
                $cnyAmount = bcmul($usdtAmount, $buyPrice, 2);

                $order = EscrowOrder::create([
                    'order_no'          => EscrowOrder::generateOrderNo(),
                    'member_id'         => 0,
                    'merchant_id'       => $listing->merchant_id,
                    'match_listing_id'  => $listing->id,
                    'order_type'        => EscrowOrder::TYPE_BUY,
                    'usdt_amount'       => $usdtAmount,
                    'cny_amount'        => $cnyAmount,
                    'price'             => $buyPrice,
                    'listing_price'     => $listing->price,
                    'pay_type'          => $payType,
                    'status'            => EscrowOrder::STATUS_PENDING,
                    'forex_order_id'    => $request->forex_order_id,
                    'forex_wallet'      => $platform->wallet_address,
                    'forex_platform_id' => $platform->id,
                    'source'            => 'forex',
                    'pool_type'         => 1,
                    'buyer_name'        => $request->buyer_name,
                ]);

                $listing->available_amount = bcsub($listing->available_amount, $usdtAmount, 6);
                $listing->save();

                return [
                    'order' => $order,
                    'merchant' => OtcMerchant::with('user')->find($matchedMerchantId),
                    'listing' => $listing,
                    'merchantLockKey' => $matchedMerchantId ? "escrow:merchant_match_lock:{$matchedMerchantId}" : null,
                    'merchantToken' => $merchantToken,
                ];
            });

            $order = $orderData['order'];
            $merchant = $orderData['merchant'];

            // 释放商户匹配锁
            if (!empty($orderData['merchantToken'])) {
                $this->releaseLock($orderData['merchantLockKey'], $orderData['merchantToken']);
            }

            // 调用合约锁定（商户池锁定）
            try {
                $this->orderService->lockOrder($order->id);
                $order->refresh();
                $this->hy('forex buy order locked', ['order_id' => $order->id]);
            } catch (\Exception $e) {
                $this->hy('forex buy lock failed', ['error' => $e->getMessage()]);
                Log::error('Forex buy order contract lock failed', [
                    'order_id' => $order->id, 'error' => $e->getMessage(),
                ]);
                try {
                    $this->orderService->cancelOrder($order->id, '合约锁定失败');
                } catch (\Exception $ce) {}
                return $this->err('订单创建成功但锁定失败，已取消，请重试', 500);
            }

            // 获取承兑商收款方式（通过 merchant -> user_id -> user_payments）
            $merchantUser = $merchant ? $merchant->user : null;
            $merchantUserId = $merchantUser ? $merchantUser->user_id : 0;
            $paymentMethods = DB::table('user_payments')
                ->where('user_id', $merchantUserId)
                ->where('status', 1)
                ->get()
                ->map(function ($m) {
                    return [
                        'type' => $m->pay_type === 'bank_card' ? 'bank' : $m->pay_type,
                        'account_name' => $m->real_name ?? '',
                        'account_no'   => $m->card_no ?? '',
                        'bank_name'    => $m->bank_name ?? '',
                        'qr_code'      => $m->code_img ? getFullPath($m->code_img) : '',
                    ];
                });

            return $this->ok([
                'order_id'        => $order->id,
                'order_no'        => $order->order_no,
                'status'          => $order->status,
                'usdt_amount'     => $order->usdt_amount,
                'cny_amount'      => $order->cny_amount,
                'price'           => $order->price,
                'merchant_name'   => $merchant && $merchant->user ? $merchant->user->username : '承兑商',
                'payment_methods' => $paymentMethods,
                'timeout_at'      => $order->timeout_at ? $order->timeout_at->toIso8601String() : null,
                'cashier_url'     => $this->getCashierUrl($order->id),
            ]);

        } catch (\Exception $e) {
            $this->hy('createBuyOrder failed', ['error' => $e->getMessage()]);
            Log::error('Forex buy order failed', ['error' => $e->getMessage()]);
            return $this->err($e->getMessage(), 500);
        } finally {
            $this->releaseLock($lockKey, $lockToken);
        }
    }

    /**
     * 外汇平台创建卖U订单（会员卖USDT / 出金）
     * 
     * 流程: 外汇平台先充值到合约forex池 → 创建订单 → 匹配承兑商 → 锁定forex池USDT → 承兑商法币付给会员 → 释放给承兑商
     * 
     * POST /api/forex/order/sell
     */
    public function createSellOrder(Request $request): JsonResponse
    {
        $platform = $this->authenticate($request);
        if (!$platform) {
            return $this->err('签名验证失败', 401);
        }

        $v = Validator::make($request->all(), [
            'forex_order_id' => 'required|string|max:64',
            'usdt_amount'    => 'required|numeric|min:1',
            'pay_method'     => 'required|in:wechat,alipay,bank',
            'seller_name'    => 'required|string|max:64',
            'seller_account' => 'required|string|max:128',
            'seller_bank'    => 'nullable|string|max:64',
            'seller_qr_code' => 'nullable|string|max:255',
        ], [
            'seller_name.required' => '请提供收款人姓名',
            'seller_account.required' => '请提供收款账号',
        ]);
        if ($v->fails()) {
            return $this->err($v->errors()->first());
        }

        if (EscrowOrder::where('forex_order_id', $request->forex_order_id)->exists()) {
            return $this->err('外汇订单号重复');
        }

        $usdtAmount = $request->usdt_amount;
        $payType = $request->pay_method;

        $lockKey = "forex:sell_lock:{$platform->id}:{$request->forex_order_id}";
        $lockToken = $this->acquireLock($lockKey, 60);
        if (!$lockToken) {
            return $this->err('请求处理中，请勿重复提交');
        }

        try {
            $this->hy('createSellOrder', [
                'platform' => $platform->id,
                'forex_order_id' => $request->forex_order_id,
                'usdt' => $usdtAmount,
            ]);

            // 匹配承兑商（买U挂单 = 承兑商 TYPE_BUY，会员卖出方向，不检查 available_amount）
            $orderData = DB::transaction(function () use ($platform, $usdtAmount, $payType, $request) {
                $query = MerchantListing::query()
                    ->where('type', MerchantListing::TYPE_BUY)
                    ->where('status', 1)
                    ->where('min_amount', '<=', $usdtAmount)
                    ->where('max_amount', '>=', $usdtAmount)
                    ->whereHas('merchant', function ($q) use ($usdtAmount) {
                        $q->where('status', OtcMerchant::STATUS_ACTIVE)
                          ->where('global_switch_status', 1);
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
                $logLines[] = '[ForexSell] ' . now()->toDateTimeString() . ' | amount=' . $usdtAmount . ' payType=' . ($payType ?? 'any');
                $logLines[] = 'Candidates(' . $candidates->count() . '):';
                foreach ($candidates as $idx => $c) {
                    $logLines[] = "  #{$idx} merchant_id={$c->merchant_id} price={$c->price} active_orders={$c->active_order_count} available={$c->available_amount}";
                }

                $listing = null;
                $merchantToken = null;
                $matchedMerchantId = null;

                foreach ($candidates as $candidate) {
                    $merchantUser = $candidate->merchant ? $candidate->merchant->user : null;
                    if (!$merchantUser || !Cache::has('user-is-online-' . $merchantUser->user_id)) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: offline (uid=" . ($merchantUser ? $merchantUser->user_id : 'null') . ")";
                        continue;
                    }

                    $hasActiveOrder = EscrowOrder::where('merchant_id', $candidate->merchant_id)
                        ->whereNotIn('status', [EscrowOrder::STATUS_COMPLETED, EscrowOrder::STATUS_CANCELLED])
                        ->exists();
                    if ($hasActiveOrder) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: has uncompleted order";
                        continue;
                    }

                    $mLockKey = "escrow:merchant_match_lock:{$candidate->merchant_id}";
                    $mToken = $this->acquireLock($mLockKey, 30);
                    if (!$mToken) {
                        $logLines[] = "  SKIP merchant_id={$candidate->merchant_id}: locked by other request";
                        continue;
                    }

                    try {
                        $merchant = OtcMerchant::lockForUpdate()->find($candidate->merchant_id);
                        if (!$merchant) {
                            $this->releaseLock($mLockKey, $mToken);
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
                        $this->hy('sell match error', ['error' => $e->getMessage()]);
                        $logLines[] = "  ERROR merchant_id={$candidate->merchant_id}: " . $e->getMessage();
                    }

                    $this->releaseLock($mLockKey, $mToken);
                }

                if (!$listing) {
                    $logLines[] = "  RESULT: no match found";
                }
                $logLines[] = '';
                @file_put_contents($logFile, implode("\n", $logLines) . "\n", FILE_APPEND | LOCK_EX);

                if (!$listing) {
                    throw new \Exception('暂无可匹配的承兑商');
                }

                // 在同一事务内检查并扣减外汇池余额（防止并发超卖）
                $lockedPlatform = ForexPlatform::lockForUpdate()->find($platform->id);
                if (!$lockedPlatform || bccomp($lockedPlatform->pool_balance, $usdtAmount, 6) < 0) {
                    throw new \Exception("外汇池余额不足: 需要 {$usdtAmount}，当前 " . ($lockedPlatform->pool_balance ?? 0));
                }
                DB::table('forex_platforms')->where('id', $platform->id)
                    ->decrement('pool_balance', $usdtAmount);

                // 使用系统卖U汇率（含价差浮动），确保利润为正
                $rateConfig = $this->rateConfigService->getCurrentRate();
                $sellPrice = (string) $rateConfig['sell_rate'];
                $cnyAmount = bcmul($usdtAmount, $sellPrice, 2);

                $order = EscrowOrder::create([
                    'order_no'          => EscrowOrder::generateOrderNo(),
                    'member_id'         => 0,
                    'merchant_id'       => $listing->merchant_id,
                    'match_listing_id'  => $listing->id,
                    'order_type'        => EscrowOrder::TYPE_SELL,
                    'usdt_amount'       => $usdtAmount,
                    'cny_amount'        => $cnyAmount,
                    'price'             => $sellPrice,
                    'listing_price'     => $listing->price,
                    'pay_type'          => $payType,
                    'status'            => EscrowOrder::STATUS_PENDING,
                    'forex_order_id'    => $request->forex_order_id,
                    'forex_wallet'      => $platform->tron_address ?: $platform->wallet_address,
                    'forex_platform_id' => $platform->id,
                    'source'            => 'forex',
                    'pool_type'         => 2,
                    'seller_name'       => $request->seller_name,
                    'seller_account'    => $request->seller_account,
                    'seller_bank'       => $request->seller_bank,
                    'seller_qr_code'    => $request->seller_qr_code,
                ]);

                // 买U挂单不扣减 available_amount（承兑商是买方，不消耗库存）

                // 原子化：在同一事务内完成 LOCKED 状态更新，避免崩溃导致状态不一致
                $orderConfig = $this->configService->getOrderConfig();
                $order->status = EscrowOrder::STATUS_LOCKED;
                $order->locked_at = now();
                $order->timeout_at = now()->addMinutes($orderConfig['timeout']);
                $order->save();

                $this->hy('forex sell 事务内DB锁定', ['orderId' => $order->id, 'amount' => $usdtAmount]);

                return [
                    'order' => $order,
                    'matchedMerchantId' => $matchedMerchantId,
                    'merchantLockKey' => $matchedMerchantId ? "escrow:merchant_match_lock:{$matchedMerchantId}" : null,
                    'merchantToken' => $merchantToken,
                    'poolDeducted' => true,
                ];
            });

            $order = $orderData['order'];

            if (!empty($orderData['merchantToken'])) {
                $this->releaseLock($orderData['merchantLockKey'], $orderData['merchantToken']);
            }

            // 推送通知（事务已提交，安全发送）
            try {
                $this->orderService->broadcastOrderStatusPublic($order, 'locked');
            } catch (\Throwable $e) {
                Log::warning('forex sell broadcast failed', ['error' => $e->getMessage()]);
            }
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
                Log::warning('forex sell notify failed', ['error' => $e->getMessage()]);
            }

            return $this->ok([
                'order_id'    => $order->id,
                'order_no'    => $order->order_no,
                'status'      => $order->status,
                'usdt_amount' => $order->usdt_amount,
                'cny_amount'  => $order->cny_amount,
                'price'       => $order->price,
                'timeout_at'  => $order->timeout_at ? $order->timeout_at->toIso8601String() : null,
                'cashier_url' => $this->getCashierUrl($order->id),
            ]);

        } catch (\Exception $e) {
            $this->hy('createSellOrder failed', ['error' => $e->getMessage()]);
            Log::error('Forex sell order failed', ['error' => $e->getMessage()]);
            return $this->err($e->getMessage(), 500);
        } finally {
            $this->releaseLock($lockKey, $lockToken);
        }
    }

    /**
     * 确认付款（买U场景：会员已付法币）
     * POST /api/forex/order/confirm-paid
     */
    public function confirmPaid(Request $request): JsonResponse
    {
        $platform = $this->authenticate($request);
        if (!$platform) {
            return $this->err('签名验证失败', 401);
        }

        $v = Validator::make($request->all(), [
            'forex_order_id' => 'required|string',
            'payment_proof'  => 'nullable|string|max:1000',
        ]);
        if ($v->fails()) {
            return $this->err($v->errors()->first());
        }

        $order = EscrowOrder::where('forex_order_id', $request->forex_order_id)
            ->where('forex_platform_id', $platform->id)
            ->first();
        if (!$order) {
            return $this->err('订单不存在', 404);
        }

        if ($order->order_type !== EscrowOrder::TYPE_BUY) {
            return $this->err('仅买U订单支持确认付款操作', 400);
        }

        // 存储付款凭证到 member_pay_info
        if ($request->filled('payment_proof')) {
            $payInfo = $order->member_pay_info ?? [];
            $payInfo['payment_proof'] = $request->payment_proof;
            $payInfo['confirmed_by'] = $platform->name ?? 'forex_platform';
            $payInfo['confirmed_at'] = now()->toIso8601String();
            $order->member_pay_info = $payInfo;
            $order->save();
        }

        try {
            $this->orderService->confirmPaid($order->id);
            $this->hy('forex confirmPaid success', ['order_id' => $order->id, 'has_proof' => $request->filled('payment_proof')]);
            return $this->ok(['status' => EscrowOrder::STATUS_PAID]);
        } catch (\Exception $e) {
            return $this->err($e->getMessage(), 500);
        }
    }

    /**
     * 查询订单状态
     * GET /api/forex/order/status
     */
    public function orderStatus(Request $request): JsonResponse
    {
        $platform = $this->authenticate($request);
        if (!$platform) {
            return $this->err('签名验证失败', 401);
        }

        $v = Validator::make($request->all(), [
            'forex_order_id' => 'required|string',
        ]);
        if ($v->fails()) {
            return $this->err($v->errors()->first());
        }

        $order = EscrowOrder::where('forex_order_id', $request->forex_order_id)
            ->where('forex_platform_id', $platform->id)
            ->first();
        if (!$order) {
            return $this->err('订单不存在', 404);
        }

        $data = [
            'order_no'     => $order->order_no,
            'order_type'   => $order->order_type,
            'status'       => $order->status,
            'status_text'  => $order->status_text,
            'usdt_amount'  => $order->usdt_amount,
            'cny_amount'   => $order->cny_amount,
            'price'        => $order->price,
            'fee'          => $order->fee,
            'chain_tx'     => $order->chain_tx_hash,
            'locked_at'    => $order->locked_at ? $order->locked_at->toIso8601String() : null,
            'timeout_at'   => $order->timeout_at ? $order->timeout_at->toIso8601String() : null,
            'completed_at' => $order->completed_at ? $order->completed_at->toIso8601String() : null,
        ];

        // 如果是买单且已锁定或已付款，返回承兑商收款方式
        if ($order->order_type === EscrowOrder::TYPE_BUY && in_array($order->status, [EscrowOrder::STATUS_LOCKED, EscrowOrder::STATUS_PAID])) {
            $merchant = OtcMerchant::with('user')->find($order->merchant_id);
            $merchantUserId = ($merchant && $merchant->user) ? $merchant->user->user_id : 0;
            $data['payment_methods'] = DB::table('user_payments')
                ->where('user_id', $merchantUserId)
                ->where('status', 1)
                ->get()
                ->map(function ($m) {
                    return [
                        'type' => $m->pay_type === 'bank_card' ? 'bank' : $m->pay_type,
                        'account_name' => $m->real_name ?? '',
                        'account_no'   => $m->card_no ?? '',
                        'bank_name'    => $m->bank_name ?? '',
                        'qr_code'      => $m->code_img ? getFullPath($m->code_img) : '',
                    ];
                });
        }

        return $this->ok($data);
    }

    /**
     * 取消订单
     * POST /api/forex/order/cancel
     */
    public function cancelOrder(Request $request): JsonResponse
    {
        $platform = $this->authenticate($request);
        if (!$platform) {
            return $this->err('签名验证失败', 401);
        }

        $v = Validator::make($request->all(), [
            'forex_order_id' => 'required|string',
            'reason'         => 'nullable|string|max:255',
        ]);
        if ($v->fails()) {
            return $this->err($v->errors()->first());
        }

        $order = EscrowOrder::where('forex_order_id', $request->forex_order_id)
            ->where('forex_platform_id', $platform->id)
            ->first();
        if (!$order) {
            return $this->err('订单不存在', 404);
        }

        // 外汇买U(TYPE_BUY)：外汇平台代会员付CNY → 平台可取消
        // 外汇卖U(TYPE_SELL)：外汇平台是卖U方 → 平台不能取消（只有已锁定未付款阶段除外）
        if ($order->order_type === EscrowOrder::TYPE_SELL && $order->status !== EscrowOrder::STATUS_LOCKED) {
            return $this->err('卖U订单在当前状态下不允许取消（卖U方不能在付款后取消）', 403);
        }

        try {
            $this->orderService->cancelOrder($order->id, $request->input('reason', '外汇平台取消'));
            $this->hy('forex cancel success', ['order_id' => $order->id]);
            return $this->ok(null, '取消成功');
        } catch (\Exception $e) {
            return $this->err($e->getMessage(), 500);
        }
    }

    /**
     * 通知外汇平台订单状态变更
     */
    private function notifyPlatform(ForexPlatform $platform, EscrowOrder $order, string $event): void
    {
        if (empty($platform->callback_url)) return;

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

        try {
            $client = new \GuzzleHttp\Client(['timeout' => 10]);
            $response = $client->post($platform->callback_url, ['json' => $payload]);
            $this->hy('callback sent', [
                'url' => $platform->callback_url,
                'status' => $response->getStatusCode(),
            ]);
        } catch (\Exception $e) {
            $this->hy('callback failed', [
                'url' => $platform->callback_url,
                'error' => $e->getMessage(),
            ]);
            Log::warning('Forex callback failed', [
                'platform_id' => $platform->id,
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * H5收银台 - 获取订单信息（通过token鉴权，无需平台签名）
     * GET /api/forex/cashier/{token}
     */
    public function cashierInfo(string $token): JsonResponse
    {
        $orderId = $this->parseCashierToken($token);
        if (!$orderId) {
            return $this->err('链接已过期或无效，请联系客服', 403);
        }

        $order = EscrowOrder::find($orderId);
        if (!$order || $order->source !== 'forex') {
            return $this->err('订单不存在', 404);
        }

        $merchant = OtcMerchant::with('user')->find($order->merchant_id);
        $merchantUser = $merchant ? $merchant->user : null;
        $merchantUserId = $merchantUser ? $merchantUser->user_id : 0;

        $statusMap = [
            EscrowOrder::STATUS_PENDING => '待匹配',
            EscrowOrder::STATUS_LOCKED => '待付款',
            EscrowOrder::STATUS_PAID => '已付款，等待放币',
            EscrowOrder::STATUS_COMPLETED => '交易完成',
            EscrowOrder::STATUS_CANCELLED => '已取消',
            EscrowOrder::STATUS_ARBITRATING => '仲裁中',
        ];

        $merchantRealName = $merchant ? $merchant->real_name : '';

        $data = [
            'order_no'     => $order->order_no,
            'order_type'   => $order->order_type,
            'status'       => $order->status,
            'status_text'  => $statusMap[$order->status] ?? '未知',
            'usdt_amount'  => $order->usdt_amount,
            'cny_amount'   => $order->cny_amount,
            'price'        => $order->price,
            'pay_type'     => $order->pay_type,
            'timeout_at'   => $order->timeout_at ? $order->timeout_at->toIso8601String() : null,
            'created_at'   => $order->created_at ? $order->created_at->toIso8601String() : null,
            'completed_at' => $order->completed_at ? $order->completed_at->toIso8601String() : null,
        ];

        // 买U订单：会员付CNY给承兑商
        if ($order->order_type === EscrowOrder::TYPE_BUY) {
            $data['buyer_name'] = $order->buyer_name ?: '';
            $data['merchant_real_name'] = $merchantRealName;

            if (in_array($order->status, [EscrowOrder::STATUS_LOCKED, EscrowOrder::STATUS_PAID])) {
                $query = DB::table('user_payments')
                    ->where('user_id', $merchantUserId)
                    ->where('status', 1);
                if ($order->pay_type) {
                    $dbPayType = $order->pay_type === 'bank' ? 'bank_card' : $order->pay_type;
                    $query->where('pay_type', $dbPayType);
                }
                $data['payment_methods'] = $query->get()->map(function ($m) {
                    return [
                        'type'         => $m->pay_type === 'bank_card' ? 'bank' : $m->pay_type,
                        'account_name' => $m->real_name ?? '',
                        'account_no'   => $m->card_no ?? '',
                        'bank_name'    => $m->bank_name ?? '',
                        'qr_code'      => $m->code_img ? getFullPath($m->code_img) : '',
                    ];
                })->values()->all();
            }
        }

        // 卖U订单：承兑商付CNY给会员
        if ($order->order_type === EscrowOrder::TYPE_SELL) {
            $data['merchant_real_name'] = $merchantRealName;

            $seller = [];
            if ($order->seller_name) $seller['name'] = $order->seller_name;
            if ($order->seller_account) $seller['account'] = $order->seller_account;
            if ($order->seller_bank) $seller['bank'] = $order->seller_bank;
            if ($order->seller_qr_code) $seller['qr_code'] = $order->seller_qr_code;
            if (!empty($seller)) {
                $data['seller_info'] = $seller;
            }
        }

        // 付款凭证
        $payInfo = $order->member_pay_info;
        if (is_array($payInfo) && !empty($payInfo['payment_proof'])) {
            $data['payment_proof'] = $payInfo['payment_proof'];
        }

        return $this->ok($data);
    }

    /**
     * H5收银台 - 确认付款（通过token鉴权）
     * POST /api/forex/cashier/{token}/confirm-paid
     */
    public function cashierConfirmPaid(Request $request, string $token): JsonResponse
    {
        $orderId = $this->parseCashierToken($token);
        if (!$orderId) {
            return $this->err('链接已过期或无效', 403);
        }

        $order = EscrowOrder::find($orderId);
        if (!$order || $order->source !== 'forex') {
            return $this->err('订单不存在', 404);
        }

        if ($order->order_type !== EscrowOrder::TYPE_BUY) {
            return $this->err('仅买U订单支持此操作', 400);
        }

        // 保存付款凭证
        if ($request->filled('payment_proof')) {
            $payInfo = $order->member_pay_info ?? [];
            $payInfo['payment_proof'] = $request->payment_proof;
            $payInfo['confirmed_by'] = 'cashier_h5';
            $payInfo['confirmed_at'] = now()->toIso8601String();
            $order->member_pay_info = $payInfo;
            $order->save();
        }

        try {
            $this->orderService->confirmPaid($order->id);
            return $this->ok(['status' => EscrowOrder::STATUS_PAID], '付款确认成功，请等待承兑商放币');
        } catch (\Exception $e) {
            return $this->err($e->getMessage(), 500);
        }
    }

    /**
     * H5收银台 - 上传付款凭证图片（通过token鉴权）
     * POST /api/forex/cashier/{token}/upload
     */
    public function cashierUpload(Request $request, string $token): JsonResponse
    {
        $orderId = $this->parseCashierToken($token);
        if (!$orderId) {
            return $this->err('链接已过期或无效', 403);
        }

        $file = $request->file('image') ?? $request->file('file');
        if (!$file) {
            return $this->err('请选择图片文件');
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->err('图片大小不能超过5MB');
        }
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            return $this->err('只支持 jpg/png/gif/webp 格式');
        }

        try {
            $filename = 'payment/' . date('Ymd') . '/' . uniqid() . '.' . $ext;
            $disk = \Storage::disk('minio');
            $disk->put($filename, file_get_contents($file->getRealPath()), 'public');
            $url = $disk->url($filename);
            return $this->ok(['url' => $url]);
        } catch (\Exception $e) {
            return $this->err('上传失败: ' . $e->getMessage(), 500);
        }
    }

    /**
     * 获取当前汇率
     * GET /api/forex/rate
     */
    public function getRate(Request $request): JsonResponse
    {
        $platform = $this->authenticate($request);
        if (!$platform) {
            return $this->err('签名验证失败', 401);
        }

        try {
            $rateConfig = $this->rateConfigService->getCurrentRate();
            return $this->ok([
                'base_rate'  => $rateConfig['base_rate'],
                'buy_price'  => $rateConfig['buy_rate'],
                'sell_price' => $rateConfig['sell_rate'],
                'updated_at' => $rateConfig['updated_at'] ?? now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            return $this->err($e->getMessage(), 500);
        }
    }
}
