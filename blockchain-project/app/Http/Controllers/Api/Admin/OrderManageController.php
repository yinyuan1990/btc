<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OrderProfitLog;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * 运营后台 - 订单管理控制器
 */
class OrderManageController extends Controller
{
    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        $this->middleware('auth:admin');
        $this->orderService = $orderService;
    }

    /**
     * 订单列表
     * GET /api/admin/order/list
     */
    public function list(Request $request): JsonResponse
    {
        $query = EscrowOrder::with([
                'member:user_id,username,phone',
                'merchant.user:user_id,username,phone',
                'forexPlatform:id,name',
            ])
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('order_type')) {
            $query->where('order_type', $request->order_type);
        }
        if ($request->filled('order_no')) {
            $query->where('order_no', 'like', '%' . $request->order_no . '%');
        }
        if ($request->filled('forex_order_id')) {
            $query->where('forex_order_id', 'like', '%' . $request->forex_order_id . '%');
        }
        if ($request->filled('source') && $request->source !== 'all') {
            if ($request->source === 'forex') {
                $query->where('source', 'forex');
            } else {
                $query->where(function ($q) {
                    $q->whereNull('source')->orWhere('source', '')->orWhere('source', 'c2c');
                });
            }
        }
        if ($request->filled('merchant_keyword')) {
            $kw = $request->merchant_keyword;
            $query->whereHas('merchant.user', function ($q) use ($kw) {
                $q->where('username', 'like', "%{$kw}%")
                  ->orWhere('phone', 'like', "%{$kw}%");
            });
        }
        if ($request->filled('member_keyword')) {
            $kw = $request->member_keyword;
            $query->whereHas('member', function ($q) use ($kw) {
                $q->where('username', 'like', "%{$kw}%")
                  ->orWhere('phone', 'like', "%{$kw}%");
            });
        }
        if ($request->filled('pay_type')) {
            $query->where('pay_type', $request->pay_type);
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }

        $perPage = (int) $request->input('per_page', 20);
        $orders = $query->paginate($perPage);

        $list = collect($orders->items())->map(function ($order) {
            $merchantUser = $order->merchant && $order->merchant->user ? $order->merchant->user : null;
            $isForex = $order->source === 'forex';

            return [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'forex_order_id' => $order->forex_order_id,
                'order_type' => $order->order_type,
                'source' => $isForex ? 'forex' : 'c2c',
                'forex_platform_name' => $order->forexPlatform ? $order->forexPlatform->name : null,
                'member_id' => $order->member_id,
                'member_name' => $order->member ? $order->member->username : ($isForex ? '外汇平台' : '-'),
                'member_phone' => $order->member ? $order->member->phone : '',
                'merchant_id' => $order->merchant_id,
                'merchant_name' => $merchantUser ? $merchantUser->username : '-',
                'merchant_phone' => $merchantUser ? $merchantUser->phone : '',
                'usdt_amount' => $order->usdt_amount,
                'cny_amount' => $order->cny_amount,
                'price' => $order->price,
                'listing_price' => $order->listing_price,
                'merchant_usdt_amount' => ($isForex && $order->listing_price && bccomp((string)$order->listing_price, '0', 4) > 0)
                    ? bcdiv((string)$order->cny_amount, (string)$order->listing_price, 6) : null,
                'fee' => $order->fee,
                'pay_type' => $order->pay_type,
                'status' => $order->status,
                'callback_status' => $isForex ? ($order->status === 3 ? 'success' : ($order->status === 4 ? 'failed' : 'pending')) : null,
                'created_at' => $order->created_at ? $order->created_at->format('Y-m-d H:i:s') : null,
                'completed_at' => $order->completed_at ? $order->completed_at->format('Y-m-d H:i:s') : null,
            ];
        });

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $orders->total(),
                'current_page' => $orders->currentPage(),
                'per_page' => $orders->perPage(),
                'last_page' => $orders->lastPage(),
            ],
        ]);
    }

    /**
     * 订单详情
     * GET /api/admin/order/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $order = EscrowOrder::with([
            'member:user_id,username,phone',
            'merchant.user:user_id,username,phone',
            'forexPlatform:id,name',
            'proofs',
            'chats.user:user_id,username'
        ])->findOrFail($id);

        $data = $order->toArray();

        $data['source'] = ($order->source === 'forex') ? 'forex' : 'c2c';
        $data['callback_status'] = ($order->source === 'forex')
            ? ($order->status === 3 ? 'success' : ($order->status === 4 ? 'failed' : 'pending'))
            : null;

        // 解析 member_pay_info JSON
        $memberPayInfo = $order->member_pay_info;
        if (is_string($memberPayInfo)) {
            $memberPayInfo = json_decode($memberPayInfo, true);
        }
        $data['member_pay_info'] = $memberPayInfo;

        // 收付款信息
        if ($order->seller_name) {
            $data['seller_info'] = [
                'name' => $order->seller_name,
                'account' => $order->seller_account,
                'bank' => $order->seller_bank,
                'qr_code' => $order->seller_qr_code,
            ];
        } else {
            $data['seller_info'] = [];
        }

        // 买U时，seller_info 可能为空，需要从承兑商的收款方式补充
        if ($order->order_type == 1 && empty($data['seller_info']['name'])) {
            $merchant = $order->merchant;
            if ($merchant) {
                $payType = $order->pay_type ?: 'bank';
                $payTypeMap = ['bank' => 'bank_card', 'alipay' => 'alipay', 'wechat' => 'wechat'];
                $dbPayType = $payTypeMap[$payType] ?? 'bank_card';

                $payment = \DB::table('user_payments')
                    ->where('user_id', $merchant->user_id)
                    ->where('pay_type', $dbPayType)
                    ->where('status', 1)
                    ->first();

                if ($payment) {
                    $data['seller_info'] = [
                        'name' => $payment->real_name,
                        'account' => $payment->card_no,
                        'bank' => $payment->bank_name ?: $payment->open_bank,
                        'qr_code' => $payment->code_img,
                    ];
                }
            }
        }

        // 双套数据：承兑商视角（挂单价格）
        if ($order->source === 'forex') {
            $listingPrice = $order->listing_price;
            if (!$listingPrice && $order->match_listing_id) {
                $ml = \App\Models\Escrow\MerchantListing::find($order->match_listing_id);
                $listingPrice = $ml ? $ml->price : null;
            }
            if ($listingPrice) {
                $data['listing_price'] = (string) $listingPrice;
                $data['merchant_usdt_amount'] = bcdiv((string) $order->cny_amount, (string) $listingPrice, 6);
            }
        }

        // 交易方实名信息
        $merchantObj = $order->merchant;
        $merchantRealName = $merchantObj ? ($merchantObj->real_name ?: '') : '';

        if ($order->order_type === EscrowOrder::TYPE_BUY) {
            if ($order->source === 'forex') {
                $data['payer_real_name'] = $order->buyer_name ?: '';
            } else {
                $mp = $order->member_id > 0
                    ? \DB::table('user_payments')->where('user_id', $order->member_id)->whereNotNull('real_name')->where('real_name', '!=', '')->first()
                    : null;
                $data['payer_real_name'] = $mp ? $mp->real_name : '';
            }
            $data['receiver_real_name'] = $merchantRealName;
        } else {
            $data['payer_real_name'] = $merchantRealName;
            if ($order->source === 'forex') {
                $data['receiver_real_name'] = $order->seller_name ?: '';
            } else {
                $mp = $order->member_id > 0
                    ? \DB::table('user_payments')->where('user_id', $order->member_id)->whereNotNull('real_name')->where('real_name', '!=', '')->first()
                    : null;
                $data['receiver_real_name'] = $mp ? $mp->real_name : '';
            }
        }

        // 利润分配记录
        $profitLog = OrderProfitLog::where('order_id', $id)->first();
        $data['profit_log'] = $profitLog;

        return response()->json([
            'code' => 0,
            'data' => $data,
        ]);
    }

    /**
     * 强制释放订单
     * POST /api/admin/order/{id}/force-release
     */
    public function forceRelease(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->orderService->releaseOrder($id);

            $order = EscrowOrder::find($id);
            $order->admin_note = $request->reason;
            $order->save();

            return response()->json([
                'code' => 0,
                'message' => '订单已强制释放',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 强制取消订单
     * POST /api/admin/order/{id}/force-cancel
     */
    public function forceCancel(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $this->orderService->cancelOrder($id);

            $order = EscrowOrder::find($id);
            $order->admin_note = $request->reason;
            $order->save();

            return response()->json([
                'code' => 0,
                'message' => '订单已强制取消',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 订单统计
     * GET /api/admin/order/stats
     */
    public function stats(Request $request): JsonResponse
    {
        $dateRange = $request->input('date_range', 'today'); // today, week, month

        $query = EscrowOrder::query();

        switch ($dateRange) {
            case 'today':
                $query->whereDate('created_at', today());
                break;
            case 'week':
                $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                break;
            case 'month':
                $query->whereMonth('created_at', now()->month);
                break;
        }

        $stats = [
            'total_count' => (clone $query)->count(),
            'total_amount' => (clone $query)->sum('cny_amount'),
            'completed_count' => (clone $query)->where('status', EscrowOrder::STATUS_COMPLETED)->count(),
            'completed_amount' => (clone $query)->where('status', EscrowOrder::STATUS_COMPLETED)->sum('cny_amount'),
            'pending_count' => (clone $query)->whereIn('status', [
                EscrowOrder::STATUS_PENDING,
                EscrowOrder::STATUS_LOCKED,
                EscrowOrder::STATUS_PAID
            ])->count(),
            'arbitrating_count' => (clone $query)->where('status', EscrowOrder::STATUS_ARBITRATING)->count(),
            'cancelled_count' => (clone $query)->where('status', EscrowOrder::STATUS_CANCELLED)->count(),
        ];

        return response()->json([
            'code' => 0,
            'data' => $stats,
        ]);
    }

    /**
     * 订单趋势图数据
     * GET /api/admin/order/trend
     */
    public function trend(Request $request): JsonResponse
    {
        $days = $request->input('days', 7);

        $data = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $count = EscrowOrder::whereDate('created_at', $date)->count();
            $amount = EscrowOrder::whereDate('created_at', $date)
                ->where('status', EscrowOrder::STATUS_COMPLETED)
                ->sum('cny_amount');

            $data[] = [
                'date' => $date,
                'count' => $count,
                'amount' => $amount,
            ];
        }

        return response()->json([
            'code' => 0,
            'data' => $data,
        ]);
    }

    /**
     * 获取订单聊天记录（客服查看）
     * GET /api/admin/order/{id}/chat
     */
    public function getChatMessages(int $id): JsonResponse
    {
        $chatService = app(\App\Services\Escrow\ChatService::class);
        $result = $chatService->getMessages($id);

        return response()->json([
            'code' => 0,
            'data' => \App\Http\Resources\ChatMessageResource::collection($result['data']),
        ]);
    }

    /**
     * 客服发送消息
     * POST /api/admin/order/{id}/chat/send
     */
    public function sendChatMessage(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'content' => 'required|string|max:500',
            'msg_type' => 'integer|in:1,2,3',
        ]);

        $chatService = app(\App\Services\Escrow\ChatService::class);
        
        // 从JWT获取admin ID
        try {
            $admin = \Tymon\JWTAuth\Facades\JWTAuth::parseToken()->authenticate();
            if (!$admin || !$admin->id) {
                throw new \Exception('无效的管理员信息');
            }
            $adminId = $admin->id;
        } catch (\Exception $e) {
            \Log::error('获取管理员信息失败', [
                'error' => $e->getMessage(),
                'order_id' => $id,
            ]);
            return response()->json([
                'code' => 401,
                'message' => '获取管理员信息失败: ' . $e->getMessage(),
            ], 401);
        }

        // 客服消息使用sender_type=3
        $chat = $chatService->sendMessage(
            $id,
            $adminId,
            3, // 客服消息
            $request->content,
            $request->file_url ?? null,
            $request->msg_type ?? 1
        );

        return response()->json([
            'code' => 0,
            'data' => new \App\Http\Resources\ChatMessageResource($chat),
            'message' => '消息已发送',
        ]);
    }

    /**
     * 订单利润分配记录
     * GET /api/admin/order/{id}/profit-log
     */
    public function profitLog(int $id): JsonResponse
    {
        $log = OrderProfitLog::where('order_id', $id)->first();

        if (!$log) {
            return response()->json([
                'code' => 0,
                'data' => null,
                'message' => '无利润分配记录',
            ]);
        }

        $merchantUser = \App\Models\User::where('user_id', $log->merchant_user_id)->first();
        $agentUser = $log->agent_user_id ? \App\Models\User::where('user_id', $log->agent_user_id)->first() : null;

        return response()->json([
            'code' => 0,
            'data' => [
                'id' => $log->id,
                'order_no' => $log->order_no,
                'order_type' => $log->order_type,
                'total_profit' => $log->total_profit,
                'parties' => array_filter([
                    [
                        'role' => '承兑商',
                        'name' => $merchantUser->username ?? '-',
                        'merchant_id' => $log->merchant_id,
                        'rate' => $log->merchant_rate,
                        'profit' => $log->merchant_profit,
                        'to' => '保证金余额',
                    ],
                    $log->general_agent_rate > 0 ? [
                        'role' => '总代理',
                        'name' => '-',
                        'rate' => $log->general_agent_rate,
                        'profit' => $log->general_agent_profit,
                        'to' => $log->general_agent_to ?? '平台（私下结佣）',
                    ] : null,
                    $log->agent_rate > 0 ? [
                        'role' => '上级代理',
                        'name' => $agentUser->username ?? ($log->agent_to ?? '-'),
                        'merchant_id' => $log->agent_id,
                        'rate' => $log->agent_rate,
                        'profit' => $log->agent_profit,
                        'to' => $log->agent_to ?? '-',
                    ] : null,
                    [
                        'role' => '平台',
                        'name' => 'OXPAY',
                        'rate' => $log->platform_rate,
                        'profit' => $log->platform_profit,
                        'to' => '平台收入',
                    ],
                ]),
                'remark' => $log->remark,
                'created_at' => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : null,
            ],
        ]);
    }

    /**
     * 利润分配记录列表
     * GET /api/admin/profit-logs
     */
    public function profitLogs(Request $request): JsonResponse
    {
        $query = OrderProfitLog::orderByDesc('created_at');

        if ($request->filled('order_no')) {
            $query->where('order_no', 'like', '%' . $request->order_no . '%');
        }
        if ($request->filled('order_type')) {
            $query->where('order_type', strtoupper($request->order_type));
        }

        // 按来源过滤: c2c / forex
        if ($request->filled('source')) {
            $source = $request->source;
            $query->whereHas('order', function ($q) use ($source) {
                if ($source === 'forex') {
                    $q->where('source', 'forex');
                } else {
                    $q->where(function ($sub) {
                        $sub->whereNull('source')->orWhere('source', '')->orWhere('source', 'c2c');
                    });
                }
            });
        }

        // 按承兑商搜索
        if ($request->filled('merchant_keyword')) {
            $kw = $request->merchant_keyword;
            $userIds = \App\Models\User::where('username', 'like', "%{$kw}%")
                ->orWhere('phone', 'like', "%{$kw}%")
                ->pluck('user_id');
            $query->whereIn('merchant_user_id', $userIds);
        }

        // 日期范围
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }

        // 快捷时间: today / month
        if ($request->filled('period')) {
            if ($request->period === 'today') {
                $query->whereDate('created_at', today());
            } elseif ($request->period === 'month') {
                $query->whereYear('created_at', now()->year)
                      ->whereMonth('created_at', now()->month);
            } elseif ($request->period === 'yesterday') {
                $query->whereDate('created_at', today()->subDay());
            }
        }

        // 汇总统计（在筛选条件基础上）
        $summaryQuery = clone $query;
        $summary = [
            'total_profit' => (float) $summaryQuery->sum('total_profit'),
            'total_merchant_profit' => (float) $summaryQuery->sum('merchant_profit'),
            'total_ga_profit' => (float) $summaryQuery->sum('general_agent_profit'),
            'total_agent_profit' => (float) $summaryQuery->sum('agent_profit'),
            'total_platform_profit' => (float) $summaryQuery->sum('platform_profit'),
            'total_count' => $summaryQuery->count(),
        ];

        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 20);
        $total = $query->count();
        $logs = $query->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $list = $logs->map(function ($log) {
            $merchantUser = \App\Models\User::where('user_id', $log->merchant_user_id)->first();
            $agentUser = $log->agent_user_id ? \App\Models\User::where('user_id', $log->agent_user_id)->first() : null;
            $gaUser = $log->general_agent_user_id ? \App\Models\User::where('user_id', $log->general_agent_user_id)->first() : null;

            $order = $log->order;
            $orderSource = 'c2c';
            if ($order && $order->source === 'forex') {
                $orderSource = 'forex';
            }

            return [
                'id' => $log->id,
                'order_no' => $log->order_no,
                'order_type' => $log->order_type,
                'source' => $orderSource,
                'total_profit' => $log->total_profit,
                'merchant_name' => $merchantUser->username ?? '-',
                'merchant_phone' => $merchantUser->phone ?? '',
                'merchant_profit' => $log->merchant_profit,
                'merchant_rate' => $log->merchant_rate,
                'general_agent_name' => $gaUser->username ?? null,
                'general_agent_profit' => $log->general_agent_profit,
                'general_agent_rate' => $log->general_agent_rate,
                'general_agent_to' => $log->general_agent_to,
                'agent_name' => $agentUser->username ?? null,
                'agent_profit' => $log->agent_profit,
                'agent_rate' => $log->agent_rate,
                'agent_to' => $log->agent_to,
                'platform_profit' => $log->platform_profit,
                'platform_rate' => $log->platform_rate,
                'remark' => $log->remark,
                'created_at' => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : null,
            ];
        });

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
                'summary' => $summary,
            ],
        ]);
    }
}
