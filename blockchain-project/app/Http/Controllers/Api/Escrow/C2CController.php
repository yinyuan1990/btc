<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;
use App\Services\ConfigService;
use App\Services\Escrow\RateConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class C2CController extends Controller
{
    protected $configService;
    protected $rateConfigService;

    public function __construct(ConfigService $configService, RateConfigService $rateConfigService)
    {
        $this->configService = $configService;
        $this->rateConfigService = $rateConfigService;
    }

    /**
     * 获取付款方式列表（用于C2C快捷交易）
     * GET /api/c2c/getPaymentMethods
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function getPaymentMethods(Request $request): JsonResponse
    {
        try {
            $orderType = $request->input('order_type'); // 1=买入(承兑商买入USDT，会员卖出) 2=卖出(承兑商卖出USDT，会员买入)
            
            if (!in_array($orderType, [1, 2])) {
                return response()->json([
                    'code' => 400,
                    'message' => 'order_type 参数错误，必须是 1 或 2',
                    'data' => null,
                ], 400);
            }

            // 获取基础汇率配置（从管理端配置读取）
            $rateConfig = $this->rateConfigService->getCurrentRate();
            $baseRateValue = $rateConfig['base_rate'];
            // C2C使用C2C专属浮动率
            $buyRate = $rateConfig['c2c_buy_rate'] ?? $rateConfig['buy_rate'];
            $sellRate = $rateConfig['c2c_sell_rate'] ?? $rateConfig['sell_rate'];

            // 三种付款方式
            $paymentMethods = ['alipay', 'bank', 'wechat'];
            $result = [];

            $currentUserId = null;
            try {
                $currentUserId = auth('api')->id();
            } catch (\Exception $e) {
                // 未登录用户，不排除
            }

            foreach ($paymentMethods as $method) {
                $bestListing = $this->getBestListing($orderType, $method, $currentUserId);
                
                if ($bestListing) {
                    $merchant = $bestListing->merchant;
                    $isOnline = $merchant 
                        && $merchant->status === OtcMerchant::STATUS_ACTIVE 
                        && $merchant->global_switch_status === 1
                        && $merchant->user 
                        && Cache::has('user-is-online-' . $merchant->user->user_id);

                    // 获取承兑商专属汇率（如果有配置）
                    $merchantRate = $this->rateConfigService->getRate($bestListing->merchant_id, $method);
                    
                    // 使用承兑商专属汇率或全局汇率
                    // orderType=2 表示会员买入USDT，使用buy_rate
                    // orderType=1 表示会员卖出USDT，使用sell_rate
                    $finalPrice = $orderType == 2 ? $merchantRate['buy_rate'] : $merchantRate['sell_rate'];

                    // 获取收款方式详情（脱敏）
                    $paymentAccount = $this->getPaymentAccount($bestListing->merchant_id, $method);

                    $result[] = [
                        'method' => $method,
                        'name' => $this->getMethodName($method),
                        'price' => round($finalPrice, 2), // 单价（CNY/USDT）
                        'listingId' => $bestListing->id,
                        'merchantId' => $bestListing->merchant_id,
                        'merchantName' => ($merchant && $merchant->user) ? $merchant->user->username : '商家',
                        'minAmount' => (float)$bestListing->min_amount,
                        'maxAmount' => (float)$bestListing->max_amount,
                        'availableAmount' => (float)$bestListing->available_amount,
                        'isOnline' => $isOnline,
                        'hasListing' => true,
                        'paymentAccount' => $paymentAccount, // 收款详情（脱敏）
                    ];
                } else {
                    // 无承兑商，使用全局汇率
                    $finalPrice = $orderType == 2 ? $buyRate : $sellRate;
                    
                    $result[] = [
                        'method' => $method,
                        'name' => $this->getMethodName($method),
                        'price' => round($finalPrice, 2), // 显示全局汇率
                        'listingId' => null,
                        'merchantId' => null,
                        'merchantName' => null,
                        'minAmount' => null,
                        'maxAmount' => null,
                        'availableAmount' => null,
                        'isOnline' => false,
                        'hasListing' => false,
                    ];
                }
            }

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'methods' => $result,
                    'baseRate' => $baseRateValue,
                    'buyRate' => $buyRate,
                    'sellRate' => $sellRate,
                    'updatedAt' => $rateConfig['updated_at'],
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('获取付款方式列表失败: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'code' => 500,
                'message' => '获取付款方式列表失败: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    /**
     * 获取最优挂单
     */
    private function getBestListing(int $orderType, string $paymentMethod, ?int $excludeUserId = null): ?MerchantListing
    {
        $query = MerchantListing::query()
            ->where('status', 1)
            ->where('available_amount', '>', 0)
            ->where('type', $orderType)
            ->whereRaw('FIND_IN_SET(?, payment_method)', [$paymentMethod]);

        $query->whereHas('merchant', function ($q) use ($excludeUserId) {
            $q->where('status', OtcMerchant::STATUS_ACTIVE)
              ->where('global_switch_status', 1)
              ->whereNotNull('deposit_tx_hash')
              ->where('deposit_tx_hash', '!=', '')
              ->where('deposit_amount', '>', 0);
            if ($excludeUserId) {
                $q->where('user_id', '!=', $excludeUserId);
            }
        });

        // 排序：卖出挂单按价格升序（最低价最优），买入挂单按价格降序（最高价最优）
        if ($orderType == 2) {
            $query->orderBy('price', 'asc');
        } else {
            $query->orderBy('price', 'desc');
        }

        $query->orderBy('created_at', 'desc');

        return $query->first();
    }

    /**
     * 获取付款方式名称
     */
    private function getMethodName(string $method): string
    {
        $names = [
            'alipay' => '支付宝',
            'bank' => '银行卡',
            'wechat' => '微信支付',
        ];
        return $names[$method] ?? $method;
    }

    /**
     * 获取收款方式详情（脱敏）
     */
    private function getPaymentAccount(int $merchantId, string $paymentMethod): ?array
    {
        try {
            $account = \DB::table('merchant_payment_methods')
                ->where('merchant_id', $merchantId)
                ->where('type', $paymentMethod)
                ->where('is_enabled', 1)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();

            if (!$account) {
                return null;
            }

            // 脱敏处理
            $maskedNumber = $this->maskAccountNumber($account->account_number, $paymentMethod);
            $maskedName = $this->maskAccountName($account->account_name);

            return [
                'accountName' => $maskedName, // 脱敏姓名
                'accountNumber' => $maskedNumber, // 脱敏账号
                'bankName' => $account->bank_name ?? null,
                'bankBranch' => $account->bank_branch ?? null,
                'qrCodeUrl' => $account->qr_code_url ?? null,
            ];
        } catch (\Exception $e) {
            \Log::error('获取收款方式详情失败: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * 账号脱敏处理
     */
    private function maskAccountNumber(string $number, string $type): string
    {
        if (!$number) {
            return '';
        }

        switch ($type) {
            case 'bank':
                // 银行卡：只显示后4位，如 **** **** **** 1234
                $length = strlen($number);
                if ($length <= 4) {
                    return $number;
                }
                return str_repeat('*', $length - 4) . substr($number, -4);

            case 'alipay':
                // 支付宝：如果是手机号，显示前3后4；如果是邮箱，显示前3和@后的域名
                if (strpos($number, '@') !== false) {
                    list($local, $domain) = explode('@', $number, 2);
                    return substr($local, 0, 3) . '***@' . $domain;
                } else {
                    // 手机号
                    $length = strlen($number);
                    if ($length <= 7) {
                        return $number;
                    }
                    return substr($number, 0, 3) . '****' . substr($number, -4);
                }

            case 'wechat':
                // 微信：显示前3后2
                $length = strlen($number);
                if ($length <= 5) {
                    return $number;
                }
                return substr($number, 0, 3) . str_repeat('*', $length - 5) . substr($number, -2);

            default:
                return $number;
        }
    }

    /**
     * 姓名脱敏处理（如：张三 -> *三）
     */
    private function maskAccountName(string $name): string
    {
        if (!$name) {
            return '';
        }

        $length = mb_strlen($name, 'UTF-8');
        if ($length <= 1) {
            return $name;
        }

        // 保留最后一个字，前面用*代替
        $lastChar = mb_substr($name, -1, 1, 'UTF-8');
        return str_repeat('*', $length - 1) . $lastChar;
    }
}
