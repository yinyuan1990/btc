<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\MerchantListing;
use App\Models\AdminLog;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    protected $escrowOrderService;

    public function __construct(EscrowOrderService $escrowOrderService)
    {
        $this->escrowOrderService = $escrowOrderService;
    }
    /**
     * 获取订单列表
     */
    public function index(Request $request)
    {
        $query = EscrowOrder::with(['member:user_id,username,phone', 'merchant']);

        // 搜索订单号
        if ($request->filled('order_no')) {
            $query->where('order_no', 'like', "%{$request->order_no}%");
        }

        // 搜索商户单号
        if ($request->filled('b_merchant_no')) {
            $query->where('b_merchant_no', 'like', "%{$request->b_merchant_no}%");
        }

        // 筛选B端商户
        if ($request->filled('b_merchant_id')) {
            $query->where('b_merchant_id', $request->b_merchant_id);
        }

        // 筛选订单类型
        if ($request->filled('order_type') && $request->order_type !== 'all') {
            $query->where('order_type', $request->order_type);
        }

        // 筛选订单状态（统一状态枚举）
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // 筛选会员
        if ($request->filled('member_id')) {
            $query->where('member_id', $request->member_id);
        }

        // 筛选承兑商
        if ($request->filled('merchant_id')) {
            $query->where('merchant_id', $request->merchant_id);
        }

        // 筛选日期范围
        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        // 排序
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // 分页
        $perPage = $request->get('per_page', 20);
        $orders = $query->paginate($perPage);

        // 添加商户信息
        $list = $orders->items();
        foreach ($list as &$order) {
            if ($order->b_merchant_id) {
                $bMerchant = \App\Models\BMerchant::find($order->b_merchant_id);
                $order->b_merchant_name = $bMerchant->merchant_name ?? '';
            }
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $orders->total(),
                'current_page' => $orders->currentPage(),
                'per_page' => $orders->perPage(),
                'last_page' => $orders->lastPage(),
            ]
        ]);
    }

    /**
     * 获取订单详情
     */
    public function show($id)
    {
        $order = EscrowOrder::with(['member', 'merchant'])
            ->find($id);

        if (!$order) {
            return response()->json([
                'code' => 404,
                'message' => '订单不存在',
                'data' => null
            ], 404);
        }

        $result = $order->toArray();

        $merchantObj = $order->merchant;
        $result['merchant_real_name'] = $merchantObj ? ($merchantObj->real_name ?: '') : '';
        $result['buyer_name'] = $order->buyer_name ?: '';

        if ($order->order_type === EscrowOrder::TYPE_BUY) {
            if ($order->source === 'forex') {
                $result['payer_real_name'] = $order->buyer_name ?: '';
            } else {
                $mp = $order->member_id > 0 ? \DB::table('user_payments')->where('user_id', $order->member_id)->whereNotNull('real_name')->first() : null;
                $result['payer_real_name'] = $mp ? ($mp->real_name ?: '') : '';
            }
            $result['receiver_real_name'] = $result['merchant_real_name'];
        } else {
            $result['payer_real_name'] = $result['merchant_real_name'];
            if ($order->source === 'forex') {
                $result['receiver_real_name'] = $order->seller_name ?: '';
            } else {
                $mp = $order->member_id > 0 ? \DB::table('user_payments')->where('user_id', $order->member_id)->whereNotNull('real_name')->first() : null;
                $result['receiver_real_name'] = $mp ? ($mp->real_name ?: '') : '';
            }
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $result
        ]);
    }

    /**
     * 强制释放订单
     */
    public function forceRelease(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $order = EscrowOrder::find($id);

        if (!$order) {
            return response()->json([
                'code' => 404,
                'message' => '订单不存在',
                'data' => null
            ], 404);
        }

        // 检查订单状态
        if ($order->status == EscrowOrder::STATUS_COMPLETED) {
            return response()->json([
                'code' => 400,
                'message' => '订单已完成，无法释放',
                'data' => null
            ], 400);
        }

        if ($order->status == EscrowOrder::STATUS_CANCELLED) {
            return response()->json([
                'code' => 400,
                'message' => '订单已取消，无法释放',
                'data' => null
            ], 400);
        }

        $oldData = $order->toArray();
        
        try {
            $this->escrowOrderService->releaseOrder($order->id);
            
            $order->refresh();
            
            $this->logAdminAction(
                auth('admin')->id(),
                'order_force_release',
                "强制释放订单 #{$id} - 原因: {$request->reason}",
                $request,
                $oldData,
                $order->toArray()
            );

            return response()->json([
                'code' => 0,
                'message' => '释放成功，链上USDT已转移',
                'data' => [
                    'order_no' => $order->order_no,
                    'chain_tx_hash' => $order->chain_tx_hash,
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error('Force release failed', [
                'order_id' => $id,
                'error' => $e->getMessage(),
            ]);
            return response()->json([
                'code' => 500,
                'message' => '释放失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 强制取消订单
     */
    public function forceCancel(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $order = EscrowOrder::find($id);

        if (!$order) {
            return response()->json([
                'code' => 404,
                'message' => '订单不存在',
                'data' => null
            ], 404);
        }

        // 检查订单状态
        if ($order->status == EscrowOrder::STATUS_COMPLETED) {
            return response()->json([
                'code' => 400,
                'message' => '订单已完成，无法取消',
                'data' => null
            ], 400);
        }

        if ($order->status == EscrowOrder::STATUS_CANCELLED) {
            return response()->json([
                'code' => 400,
                'message' => '订单已取消',
                'data' => null
            ], 400);
        }

        $oldData = $order->toArray();
        $needContract = in_array($order->status, [EscrowOrder::STATUS_LOCKED, EscrowOrder::STATUS_PAID])
                        && !empty($order->chain_tx_hash);

        try {
            if ($needContract) {
                $this->escrowOrderService->cancelOrder($order->id, "管理员强制取消: {$request->reason}");
            } else {
                DB::transaction(function () use ($order) {
                    $order = EscrowOrder::lockForUpdate()->find($order->id);

                    $order->status = EscrowOrder::STATUS_CANCELLED;
                    $order->cancelled_at = now();
                    $order->save();

                    // 恢复挂单可用额度（仅SELL挂单，BUY挂单不扣减所以不需恢复）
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
                        }
                        if ($listing) {
                            $listing->available_amount = bcadd($listing->available_amount, $order->usdt_amount, 6);
                            $listing->save();
                        }
                    }

                    // 卖U单：退还资产
                    if ($order->order_type === EscrowOrder::TYPE_SELL) {
                        if ($order->source === 'forex' && $order->forex_platform_id) {
                            \App\Models\ForexPlatform::where('id', $order->forex_platform_id)
                                ->increment('pool_balance', $order->usdt_amount);
                        } elseif ($order->member_id > 0) {
                            app(\App\Services\Escrow\MemberAssetService::class)
                                ->unfreezeUsdt($order->member_id, $order->usdt_amount, $order->id);
                        }
                    }
                });
            }
        } catch (\Exception $e) {
            \Log::error('Force cancel failed', ['order_id' => $id, 'error' => $e->getMessage()]);
            return response()->json([
                'code' => 500,
                'message' => '取消失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }

        $order->refresh();
        $this->logAdminAction(
            auth('admin')->id(),
            'order_force_cancel',
            "强制取消订单 #{$id}" . ($needContract ? '(含合约取消)' : '') . " - 原因: {$request->reason}",
            $request,
            $oldData,
            $order->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '取消成功' . ($needContract ? '（合约资产已退回）' : ''),
            'data' => null
        ]);
    }

    /**
     * 订单统计
     */
    public function stats()
    {
        $today = date('Y-m-d');
        
        // 今日订单数
        $todayOrders = EscrowOrder::whereDate('created_at', $today)->count();
        
        // 待处理订单（仲裁中）
        $pendingOrders = EscrowOrder::where('status', EscrowOrder::STATUS_ARBITRATING)->count();
        
        // 已完成订单
        $completedOrders = EscrowOrder::where('status', EscrowOrder::STATUS_COMPLETED)->count();
        
        // 今日交易额
        $todayAmount = EscrowOrder::whereDate('created_at', $today)
            ->where('status', EscrowOrder::STATUS_COMPLETED)
            ->sum('usdt_amount');

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'today_orders' => $todayOrders,
                'pending_orders' => $pendingOrders,
                'completed_orders' => $completedOrders,
                'today_amount' => $todayAmount,
            ]
        ]);
    }

    /**
     * 订单趋势
     */
    public function trend(Request $request)
    {
        $days = $request->get('days', 7);
        $startDate = date('Y-m-d', strtotime("-{$days} days"));
        
        $trend = EscrowOrder::whereBetween('created_at', [$startDate, date('Y-m-d') . ' 23:59:59'])
            ->select(
                DB::raw('DATE(created_at) as date'),
                DB::raw('count(*) as order_count'),
                DB::raw('sum(case when status = ' . EscrowOrder::STATUS_COMPLETED . ' then usdt_amount else 0 end) as total_amount')
            )
            ->groupBy('date')
            ->orderBy('date', 'asc')
            ->get();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $trend
        ]);
    }

    /**
     * 获取订单聊天记录
     */
    public function chat($id)
    {
        try {
            $order = \App\Models\Escrow\EscrowOrder::find($id);

            if (!$order) {
                return response()->json([
                    'code' => 404,
                    'message' => '订单不存在',
                    'data' => null
                ], 404);
            }

            // 使用 ChatService 获取聊天记录（自动解密）
            $chatService = app(\App\Services\Escrow\ChatService::class);
            
            // 如果订单处于仲裁状态，获取完整聊天记录（包括归档的）
            $includeArchived = $order->status === \App\Models\Escrow\EscrowOrder::STATUS_ARBITRATING;
            
            if ($includeArchived) {
                $messages = $chatService->getFullMessages($id);
                return response()->json([
                    'code' => 0,
                    'message' => 'success',
                    'data' => [
                        'data' => $messages,
                        'total' => count($messages),
                        'includes_archived' => true,
                    ]
                ]);
            } else {
                $messages = $chatService->getMessages($id);
                return response()->json([
                    'code' => 0,
                    'message' => 'success',
                    'data' => $messages
                ]);
            }
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取聊天记录失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 发送聊天消息（管理员/客服）
     */
    public function sendChatMessage($id, Request $request)
    {
        try {
            $order = \App\Models\Escrow\EscrowOrder::find($id);

            if (!$order) {
                return response()->json([
                    'code' => 404,
                    'message' => '订单不存在',
                    'data' => null
                ], 404);
            }

            $validator = Validator::make($request->all(), [
                'content' => 'required_without:file_url|string',
                'file_url' => 'required_without:content|string',
                'msg_type' => 'required|integer|in:1,2', // 1=文本 2=图片
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'code' => 422,
                    'message' => '参数验证失败',
                    'data' => $validator->errors()
                ], 422);
            }

            // 使用 ChatService 发送消息（自动加密）
            $chatService = app(\App\Services\Escrow\ChatService::class);
            
            $admin = $request->user('admin');
            
            // 发送消息（支持文本和图片）
            $message = $chatService->sendMessage(
                $id,
                $admin->id,
                3, // sender_type: 3=客服/系统
                $request->content ?? '', // 文本内容
                $request->file_url ?? null, // 图片URL
                $request->msg_type ?? 1 // 消息类型：1=文本，2=图片
            );

            return response()->json([
                'code' => 0,
                'message' => '发送成功',
                'data' => $message
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '发送失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 记录管理员操作日志
     */
    private function logAdminAction($adminId, $type, $content, $request, $oldData = null, $newData = null)
    {
        AdminLog::create([
            'admin_id' => $adminId,
            'type' => $type,
            'content' => $content,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'old_data' => $oldData ? json_encode($oldData) : null,
            'new_data' => $newData ? json_encode($newData) : null,
            'created_at' => now(),
        ]);
    }
}
