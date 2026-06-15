<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\GaCommissionLog;
use App\Models\Escrow\GaCommissionSummary;
use App\Services\Escrow\MerchantService;
use App\Services\Escrow\ProfitShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MerchantController extends Controller
{
    protected MerchantService $merchantService;
    protected ProfitShareService $profitShareService;

    public function __construct(
        MerchantService $merchantService,
        ProfitShareService $profitShareService
    ) {
        $this->merchantService = $merchantService;
        $this->profitShareService = $profitShareService;
    }

    /**
     * 获取承兑商信息
     * GET /api/escrow/merchant/info
     */
    public function getInfo(): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();

            $frozenInOrders = \App\Models\Escrow\EscrowOrder::where('merchant_id', $merchant->id)
                ->where('order_type', \App\Models\Escrow\EscrowOrder::TYPE_BUY)
                ->whereNotIn('status', [
                    \App\Models\Escrow\EscrowOrder::STATUS_COMPLETED,
                    \App\Models\Escrow\EscrowOrder::STATUS_CANCELLED,
                ])
                ->sum('usdt_amount');

            $frozenInWithdrawals = \App\Models\WithdrawalRecord::where('user_id', $merchant->user_id)
                ->where('status', \App\Models\WithdrawalRecord::STATUS_PENDING)
                ->sum('amount');

            $totalFrozen = bcadd((string)$frozenInOrders, (string)$frozenInWithdrawals, 6);
            $available = bcsub((string)$merchant->deposit_amount, $totalFrozen, 6);
            if (bccomp($available, '0', 6) < 0) {
                $available = '0.000000';
            }

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'id' => $merchant->id,
                    'userId' => $merchant->user_id,
                    'depositAmount' => $merchant->deposit_amount,
                    'depositFrozen' => $totalFrozen,
                    'depositAvailable' => $available,
                    'totalTradeCount' => $merchant->total_trade_count ?? 0,
                    'totalTradeAmount' => $merchant->total_trade_amount ?? '0',
                    'status' => $merchant->status,
                    'walletAddress' => $merchant->wallet_address,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 获取我的挂单列表
     * GET /api/escrow/merchant/listings
     */
    public function getMyListings(Request $request): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            
            $status = $request->input('status');
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 20);

            $query = MerchantListing::where('merchant_id', $merchant->id);

            if ($status !== null) {
                $query->where('status', $status);
            }

            $query->orderBy('created_at', 'desc');

            $total = $query->count();
            $listings = $query->skip(($page - 1) * $pageSize)
                ->take($pageSize)
                ->get();

            $list = $listings->map(function ($listing) {
                return [
                    'id' => $listing->id,
                    'type' => $listing->type,
                    'paymentMethod' => $listing->payment_method ?? 'bank',
                    'price' => $listing->price,
                    'minAmount' => $listing->min_amount,
                    'maxAmount' => $listing->max_amount,
                    'availableAmount' => $listing->available_amount,
                    'status' => $listing->status,
                    'createdAt' => $listing->created_at->toDateTimeString(),
                ];
            });

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => $list,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 创建挂单
     * POST /api/escrow/merchant/listing/create
     */
    public function createListing(Request $request): JsonResponse
    {
        $orderConfig = app(\App\Services\ConfigService::class)->getOrderConfig();
        $minUsdt = $orderConfig['min_amount'] ?? 10;
        $maxUsdt = $orderConfig['max_amount'] ?? 50000;

        $request->validate([
            'type' => 'required|in:1,2',
            'payment_method' => 'required',
            'price' => 'required|numeric|min:0.0001',
            'min_amount' => "required|numeric|min:{$minUsdt}|max:{$maxUsdt}",
            'max_amount' => "required|numeric|min:{$minUsdt}|max:{$maxUsdt}|gte:min_amount",
        ], [
            'min_amount.min' => "最小金额不能低于 {$minUsdt} USDT",
            'min_amount.max' => "最小金额不能超过 {$maxUsdt} USDT",
            'max_amount.min' => "最大金额不能低于 {$minUsdt} USDT",
            'max_amount.max' => "最大金额不能超过 {$maxUsdt} USDT",
            'max_amount.gte' => '最大金额不能小于最小金额',
            'price.required' => '请输入价格',
            'price.min' => '价格必须大于0',
            'payment_method.required' => '请选择至少一种收款方式',
        ]);

        // payment_method 可以是数组或逗号分隔字符串
        $paymentMethod = $request->payment_method;
        if (is_array($paymentMethod)) {
            $paymentMethod = implode(',', $paymentMethod);
        }
        $allowed = ['bank', 'alipay', 'wechat'];
        foreach (explode(',', $paymentMethod) as $m) {
            if (!in_array(trim($m), $allowed)) {
                return response()->json(['code' => 1, 'message' => '无效的支付方式: ' . $m], 400);
            }
        }
        try {
            $merchant = $this->getMerchant();

            $payTypeMap = ['bank' => 'bank_card', 'alipay' => 'alipay', 'wechat' => 'wechat'];
            $disabledMethods = [];
            foreach (explode(',', $paymentMethod) as $m) {
                $dbPayType = $payTypeMap[trim($m)] ?? trim($m);
                $enabled = \DB::table('user_payments')
                    ->where('user_id', $merchant->user_id)
                    ->where('pay_type', $dbPayType)
                    ->where('status', 1)
                    ->exists();
                if (!$enabled) {
                    $nameMap = ['bank' => '银行卡', 'alipay' => '支付宝', 'wechat' => '微信'];
                    $disabledMethods[] = $nameMap[trim($m)] ?? trim($m);
                }
            }
            if (!empty($disabledMethods)) {
                return response()->json([
                    'code' => 4010,
                    'message' => '以下收款方式未启用：' . implode('、', $disabledMethods) . '，请先到收款方式中添加并启用',
                ], 200);
            }

            $data = $request->all();
            $data['payment_method'] = $paymentMethod;

            if ((int)$request->type === 2) {
                if (bccomp($request->max_amount, $merchant->deposit_amount, 6) > 0) {
                    return response()->json([
                        'code' => 1,
                        'message' => '最大金额不能超过保证金余额（' . $merchant->deposit_amount . ' USDT）',
                    ], 400);
                }
                $data['available_amount'] = $merchant->deposit_amount;
            } else {
                $data['available_amount'] = $request->max_amount;
            }
            
            $listing = $this->merchantService->createListing($merchant->id, $data);

            return response()->json([
                'code' => 0,
                'message' => '挂单创建成功',
                'data' => $listing,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 更新挂单
     * PUT /api/escrow/merchant/listing/{id}
     */
    public function updateListing(Request $request, int $id): JsonResponse
    {
        $orderConfig = app(\App\Services\ConfigService::class)->getOrderConfig();
        $minUsdt = $orderConfig['min_amount'] ?? 10;
        $maxUsdt = $orderConfig['max_amount'] ?? 50000;

        $request->validate([
            'payment_method' => 'nullable',
            'price' => 'nullable|numeric|min:0.0001',
            'min_amount' => "nullable|numeric|min:{$minUsdt}|max:{$maxUsdt}",
            'max_amount' => "nullable|numeric|min:{$minUsdt}|max:{$maxUsdt}",
            'available_amount' => 'nullable|numeric|min:0',
        ]);

        if ($request->filled('payment_method')) {
            $paymentMethod = $request->payment_method;
            if (is_array($paymentMethod)) {
                $paymentMethod = implode(',', $paymentMethod);
            }
            $allowed = ['bank', 'alipay', 'wechat'];
            foreach (explode(',', $paymentMethod) as $m) {
                if (!in_array(trim($m), $allowed)) {
                    return response()->json(['code' => 1, 'message' => '无效的支付方式: ' . $m], 400);
                }
            }
        }

        try {
            $merchant = $this->getMerchant();

            $methodsToCheck = $paymentMethod ?? null;
            if (!$methodsToCheck) {
                $existing = MerchantListing::where('id', $id)->where('merchant_id', $merchant->id)->first();
                if ($existing) {
                    $methodsToCheck = $existing->payment_method;
                }
            }
            if ($methodsToCheck) {
                $payTypeMap = ['bank' => 'bank_card', 'alipay' => 'alipay', 'wechat' => 'wechat'];
                $disabledMethods = [];
                foreach (explode(',', $methodsToCheck) as $m) {
                    $dbPayType = $payTypeMap[trim($m)] ?? trim($m);
                    $enabled = \DB::table('user_payments')
                        ->where('user_id', $merchant->user_id)
                        ->where('pay_type', $dbPayType)
                        ->where('status', 1)
                        ->exists();
                    if (!$enabled) {
                        $nameMap = ['bank' => '银行卡', 'alipay' => '支付宝', 'wechat' => '微信'];
                        $disabledMethods[] = $nameMap[trim($m)] ?? trim($m);
                    }
                }
                if (!empty($disabledMethods)) {
                    return response()->json([
                        'code' => 4010,
                        'message' => '以下收款方式未启用：' . implode('、', $disabledMethods) . '，请先到收款方式中添加并启用',
                    ], 200);
                }
            }

            $listing = MerchantListing::where('id', $id)
                ->where('merchant_id', $merchant->id)
                ->firstOrFail();

            $data = $request->all();
            if (isset($paymentMethod)) {
                $data['payment_method'] = $paymentMethod;
            }
            $listing = $this->merchantService->updateListing($id, $data);

            return response()->json([
                'code' => 0,
                'message' => '挂单更新成功',
                'data' => $listing,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 停用挂单
     * POST /api/escrow/merchant/listing/{id}/deactivate
     */
    public function deactivateListing(int $id): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            MerchantListing::where('id', $id)
                ->where('merchant_id', $merchant->id)
                ->firstOrFail();

            $this->merchantService->deactivateListing($id);

            return response()->json([
                'code' => 0,
                'message' => '挂单已停用',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 删除挂单
     * DELETE /api/escrow/merchant/listing/{id}
     */
    public function deleteListing(int $id): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            $listing = MerchantListing::where('id', $id)
                ->where('merchant_id', $merchant->id)
                ->firstOrFail();

            // 订单表没有 listing_id，按 merchant_id 检查是否有进行中的订单
            // 状态：0=待匹配 1=已锁定 2=已付款 5=仲裁中 都算进行中
            $activeCount = \App\Models\Escrow\EscrowOrder::where('merchant_id', $merchant->id)
                ->whereNotIn('status', [
                    \App\Models\Escrow\EscrowOrder::STATUS_COMPLETED,   // 3
                    \App\Models\Escrow\EscrowOrder::STATUS_CANCELLED    // 4
                ])
                ->count();

            if ($activeCount > 0) {
                return response()->json([
                    'code' => 4002,
                    'message' => "您有 {$activeCount} 笔进行中的订单，请等待订单完成后再删除挂单",
                ]);
            }

            $listing->delete();

            return response()->json([
                'code' => 0,
                'message' => '挂单已删除',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 缴纳保证金
     * POST /api/escrow/merchant/deposit
     */
    public function depositMargin(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric|min:0.000001',
        ]);

        try {
            $merchant = $this->getMerchant();
            $this->merchantService->depositMargin($merchant->id, $request->amount);

            return response()->json([
                'code' => 0,
                'message' => '保证金缴纳成功',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 申请退还保证金
     * POST /api/escrow/merchant/withdraw-request
     */
    public function requestWithdrawMargin(): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            $this->merchantService->requestWithdrawMargin($merchant->id);

            return response()->json([
                'code' => 0,
                'message' => '退还申请已提交，需等待72小时',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 执行退还保证金
     * POST /api/escrow/merchant/withdraw-execute
     */
    public function executeWithdrawMargin(): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            $this->merchantService->executeWithdrawMargin($merchant->id);

            return response()->json([
                'code' => 0,
                'message' => '保证金已退还',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 查询退还状态
     * GET /api/escrow/merchant/withdraw-status
     */
    public function withdrawStatus(): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            $status = $this->merchantService->canWithdrawMargin($merchant->id);

            return response()->json([
                'code' => 0,
                'data' => $status,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 设置分润配置
     * POST /api/escrow/merchant/profit-share
     */
    public function setProfitShare(Request $request): JsonResponse
    {
        $request->validate([
            'shares' => 'required|array|min:1|max:10',
            'shares.*.address' => 'required|string',
            'shares.*.rate' => 'required|integer|min:1|max:1000',
        ]);

        try {
            $merchant = $this->getMerchant();
            $this->profitShareService->setProfitShareConfig($merchant->id, $request->shares);

            return response()->json([
                'code' => 0,
                'message' => '分润配置已更新',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 获取分润配置
     * GET /api/escrow/merchant/profit-share
     */
    public function getProfitShare(): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            $config = $this->profitShareService->getProfitShareConfig($merchant->id);

            return response()->json([
                'code' => 0,
                'data' => $config,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 总代理佣金明细
     */
    public function gaCommissionLogs(Request $request): JsonResponse
    {
        try {
            $merchant = $this->getMerchant();
            $page = (int) $request->input('page', 1);
            $perPage = (int) $request->input('per_page', 10);

            $summary = GaCommissionSummary::where('merchant_id', $merchant->id)->first();

            if (!$summary && !$merchant->is_general_agent) {
                return response()->json([
                    'code' => 0,
                    'data' => [
                        'summary' => null,
                        'list' => [],
                        'total' => 0,
                        'page' => $page,
                        'per_page' => $perPage,
                    ],
                ]);
            }

            $query = GaCommissionLog::where('merchant_id', $merchant->id)->orderByDesc('id');
            $total = $query->count();
            $list = $query->skip(($page - 1) * $perPage)
                ->take($perPage)
                ->get()
                ->map(function ($log) {
                    return [
                        'id' => $log->id,
                        'order_no' => $log->order_no,
                        'amount' => $log->amount,
                        'type' => $log->type,
                        'remark' => $log->remark,
                        'created_at' => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : null,
                    ];
                });

            return response()->json([
                'code' => 0,
                'data' => [
                    'summary' => $summary ? [
                        'total_earned' => $summary->total_earned,
                        'total_paid' => $summary->total_paid,
                        'unpaid' => $summary->unpaid,
                    ] : ['total_earned' => '0', 'total_paid' => '0', 'unpaid' => '0'],
                    'list' => $list,
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $perPage,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => $e->getMessage()], 400);
        }
    }

    /**
     * 获取当前用户的承兑商信息
     */
    protected function getMerchant(): OtcMerchant
    {
        $userId = auth()->id();
        $merchant = OtcMerchant::where('user_id', $userId)->first();

        if (!$merchant) {
            throw new \Exception('您不是承兑商');
        }

        return $merchant;
    }
}
