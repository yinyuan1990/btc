<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ListingController extends Controller
{
    /**
     * 获取挂单列表
     * GET /api/escrow/listing/list
     * @param type 1=买入(承兑商买入USDT，会员卖出) 2=卖出(承兑商卖出USDT，会员买入)
     */
    public function list(Request $request): JsonResponse
    {
        try {
            // 兼容 type 和 order_type 参数
            $type = $request->input('type') ?? $request->input('order_type');
            $paymentMethod = $request->input('payment_method') ?? $request->input('paymentMethod');
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 20);

            // 性能优化：商户列表缓存5分钟
            $cacheKey = 'escrow:listing:list:' . md5($page . ':' . $pageSize . ':' . $type . ':' . $paymentMethod);
            return \Illuminate\Support\Facades\Cache::remember($cacheKey, 300, function () use ($request) {
                return $this->fetchListingList($request);
            });
        } catch (\Exception $e) {
            \Log::error('获取挂单列表失败: ' . $e->getMessage());
            
            // 返回空列表而不是报错
            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'list' => [],
                    'total' => 0,
                    'page' => $request->input('page', 1),
                    'pageSize' => $request->input('pageSize', 20),
                ],
            ]);
        }
    }

    /**
     * 获取挂单列表（内部方法）
     */
    private function fetchListingList(Request $request): JsonResponse
    {
        try {
            // 检查表是否存在
            if (!\Schema::hasTable('merchant_listings')) {
                return response()->json([
                    'code' => 0,
                    'message' => 'success',
                    'data' => [
                        'list' => [],
                        'total' => 0,
                        'page' => $request->input('page', 1),
                        'pageSize' => $request->input('pageSize', 20),
                    ],
                ]);
            }

            $type = $request->input('type') ?? $request->input('order_type');
            $paymentMethod = $request->input('payment_method') ?? $request->input('paymentMethod');
            $page = $request->input('page', 1);
            $pageSize = $request->input('pageSize', 20);

            $query = MerchantListing::query()
                ->where('status', 1) // 只显示启用的挂单
                ->where('available_amount', '>', 0); // 只显示有可用额度的

            // 只显示全局开关开启且商户状态正常的挂单
            $query->whereHas('merchant', function ($q) {
                $q->where('status', OtcMerchant::STATUS_ACTIVE)
                  ->where('global_switch_status', 1);
            });

            // 根据类型筛选
            if ($type) {
                $query->where('type', $type);
            }

            // 支付方式筛选（bank|alipay|wechat）
            if ($paymentMethod) {
                $query->whereRaw('FIND_IN_SET(?, payment_method)', [$paymentMethod]);
            }

            // 排序：卖出挂单按价格升序，买入挂单按价格降序
            if ($type == 2) {
                $query->orderBy('price', 'asc');
            } elseif ($type == 1) {
                $query->orderBy('price', 'desc');
            }

            $query->orderBy('created_at', 'desc');

            $total = $query->count();
            $listings = $query->skip(($page - 1) * $pageSize)
                ->take($pageSize)
                ->get();

            // 格式化数据
            $list = $listings->map(function ($listing) {
                try {
                    $merchant = $listing->merchant;
                    $user = $merchant ? $merchant->user : null;
                    
                    return [
                        'id' => $listing->id,
                        'merchantId' => $listing->merchant_id,
                        'type' => $listing->type,
                        'paymentMethod' => $listing->payment_method ?? 'bank',
                        'price' => $listing->price,
                        'minAmount' => $listing->min_amount,
                        'maxAmount' => $listing->max_amount,
                        'availableAmount' => $listing->available_amount,
                        'status' => $listing->status,
                        'merchant' => [
                            'id' => $merchant->id ?? 0,
                            'userId' => $merchant->user_id ?? 0,
                            'totalTradeCount' => $merchant->total_trade_count ?? 0,
                            'totalTradeAmount' => $merchant->total_trade_amount ?? '0',
                            'user' => [
                                'username' => $user->username ?? '商家',
                                'avatar' => $user->avatar ?? null,
                            ],
                        ],
                        'createdAt' => $listing->created_at->toDateTimeString(),
                    ];
                } catch (\Exception $e) {
                    \Log::error('格式化挂单数据失败: ' . $e->getMessage());
                    return null;
                }
            })->filter();

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'list' => $list->values(),
                    'total' => $total,
                    'page' => $page,
                    'pageSize' => $pageSize,
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('获取挂单列表失败: ' . $e->getMessage());
            
            // 返回空列表而不是报错
            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'list' => [],
                    'total' => 0,
                    'page' => $request->input('page', 1),
                    'pageSize' => $request->input('pageSize', 20),
                ],
            ]);
        }
    }

    /**
     * 挂单详情
     * GET /api/escrow/listing/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $listing = MerchantListing::with(['merchant.user'])
            ->where('id', $id)
            ->where('status', 1)
            ->first();

        if (!$listing) {
            return response()->json([
                'code' => 404,
                'message' => '挂单不存在或已下架',
                'data' => null,
            ], 404);
        }

        $data = [
            'id' => $listing->id,
            'merchantId' => $listing->merchant_id,
            'type' => $listing->type,
            'paymentMethod' => $listing->payment_method ?? 'bank',
            'price' => $listing->price,
            'minAmount' => $listing->min_amount,
            'maxAmount' => $listing->max_amount,
            'availableAmount' => $listing->available_amount,
            'status' => $listing->status,
            'merchant' => [
                'id' => $listing->merchant->id,
                'userId' => $listing->merchant->user_id,
                'totalTradeCount' => $listing->merchant->total_trade_count ?? 0,
                'totalTradeAmount' => $listing->merchant->total_trade_amount ?? '0',
                'user' => [
                    'username' => $listing->merchant->user->username ?? '商家',
                    'avatar' => $listing->merchant->user->avatar ?? null,
                ],
            ],
            'createdAt' => $listing->created_at->toDateTimeString(),
        ];

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $data,
        ]);
    }
}
