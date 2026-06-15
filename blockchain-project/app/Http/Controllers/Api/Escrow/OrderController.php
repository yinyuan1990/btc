<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Http\Resources\EscrowOrderResource;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\MerchantListing;
use App\Models\Escrow\OtcMerchant;
use App\Services\Escrow\EscrowOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class OrderController extends Controller
{
    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        $this->orderService = $orderService;
    }

    /**
     * 创建订单（系统自动撮合承兑商）
     * POST /api/escrow/order/create
     *
     * 前端仅提交方向、金额和支付方式，不由用户选择具体承兑商。
     * 后端根据条件在承兑商委托池中自动匹配合适的挂单。
     */
    public function create(Request $request): JsonResponse
    {
        $request->validate([
            'order_type'   => 'required|in:1,2', // 1=会员卖出USDT，2=会员买入USDT
            'pay_type'     => 'required|string', // 支付/收款方式：bank/alipay/wechat
            'usdt_amount'  => 'required|numeric|min:0.000001',
            'cny_amount'   => 'required|numeric|min:0.01',
        ]);

        try {
            $userId = auth()->id();

            // 由订单服务内部根据 order_type + pay_type + 金额 自动匹配合适的承兑商挂单
            if ((int)$request->order_type === 2) {
                // 会员买入USDT
                $order = $this->orderService->createBuyOrderByConditions(
                    $userId,
                    $request->usdt_amount,
                    $request->cny_amount,
                    $request->pay_type
                );
            } else {
                // 会员卖出USDT
                $order = $this->orderService->createSellOrderByConditions(
                    $userId,
                    $request->usdt_amount,
                    $request->cny_amount,
                    $request->pay_type
                );
            }

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'order_id' => $order->id,
                    'order_no' => $order->order_no,
                    'status'   => $order->status,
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
     * 订单列表
     * GET /api/escrow/order/list
     */
    public function list(Request $request): JsonResponse
    {
        $userId = auth()->id();
        $status = $request->input('status');
        $role = $request->input('role');
        $orderType = $request->input('order_type');

        $query = EscrowOrder::with(['merchant.user'])->orderByDesc('created_at');

        if ($role === 'merchant') {
            $merchant = OtcMerchant::where('user_id', $userId)->first();
            if ($merchant) {
                $query->where('merchant_id', $merchant->id);
            } else {
                $query->where('merchant_id', -1);
            }
        } else {
            $query->where('member_id', $userId);
        }

        if ($status !== null && $status !== '') {
            $query->where('status', $status);
        }

        if ($orderType !== null && $orderType !== '') {
            $query->where('order_type', (int)$orderType);
        }

        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
        if ($dateFrom) {
            $query->where('created_at', '>=', $dateFrom . ' 00:00:00');
        }
        if ($dateTo) {
            $query->where('created_at', '<=', $dateTo . ' 23:59:59');
        }

        $orders = $query->paginate(20);

        return response()->json([
            'code' => 0,
            'data' => [
                'data' => EscrowOrderResource::collection($orders->items()),
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
                'from' => $orders->firstItem(),
                'to' => $orders->lastItem(),
            ],
        ]);
    }

    /**
     * 订单详情
     * GET /api/escrow/order/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $userId = auth()->id();

        $merchant = OtcMerchant::where('user_id', $userId)->first();
        $order = EscrowOrder::where('id', $id)
            ->where(function ($q) use ($userId, $merchant) {
                $q->where('member_id', $userId);
                if ($merchant) {
                    $q->orWhere('merchant_id', $merchant->id);
                }
            })
            ->with(['merchant.user', 'proofs', 'chats'])
            ->firstOrFail();

        $isMerchant = $merchant && $order->merchant_id === $merchant->id;

        $data = (new EscrowOrderResource($order))->toArray(request());
        $data['isMerchant'] = $isMerchant;
        $data['fee'] = $order->fee;
        $data['actualAmount'] = $order->actual_amount;
        $data['source'] = $order->source;
        $data['forexOrderId'] = $order->forex_order_id;
        $data['orderType'] = $order->order_type;
        $data['payType'] = $order->pay_type;
        $data['paymentProof'] = $order->payment_proof;

        // 双套数据：外汇订单承兑商视角用挂单价格
        if ($order->source === 'forex' && $order->listing_price) {
            $listingPrice = (string) $order->listing_price;
            $merchantUsdt = bcdiv((string) $order->cny_amount, $listingPrice, 6);
            $data['listingPrice'] = $listingPrice;
            $data['merchantUsdtAmount'] = $merchantUsdt;
        } elseif ($order->source === 'forex' && $order->match_listing_id) {
            $ml = \App\Models\Escrow\MerchantListing::find($order->match_listing_id);
            if ($ml) {
                $listingPrice = (string) $ml->price;
                $merchantUsdt = bcdiv((string) $order->cny_amount, $listingPrice, 6);
                $data['listingPrice'] = $listingPrice;
                $data['merchantUsdtAmount'] = $merchantUsdt;
            }
        }

        // 外汇卖U订单: 返回卖家（会员）收款信息给承兑商
        if ($isMerchant && $order->order_type === EscrowOrder::TYPE_SELL && $order->source === 'forex') {
            $data['sellerPayment'] = [
                'name'    => $order->seller_name,
                'account' => $order->seller_account,
                'bank'    => $order->seller_bank,
                'qrCode'  => $order->seller_qr_code,
                'payType' => $order->pay_type,
            ];
        }

        // 承兑商看买U订单: 返回承兑商自己的收款方式（让买家知道付到哪）
        if ($isMerchant && $order->order_type === EscrowOrder::TYPE_BUY) {
            $merchantUserId = $merchant->user_id;
            $query = DB::table('user_payments')
                ->where('user_id', $merchantUserId)
                ->where('status', 1);
            if ($order->pay_type) {
                $dbPayType = $order->pay_type === 'bank' ? 'bank_card' : $order->pay_type;
                $query->where('pay_type', $dbPayType);
            }
            $allMethods = $query->orderByDesc('is_default')->orderByDesc('id')->get();
            $data['merchantPaymentMethods'] = $allMethods->groupBy('pay_type')->map(function ($group) {
                return $group->first();
            })->values()->map(function ($m) {
                $type = $m->pay_type === 'bank_card' ? 'bank' : $m->pay_type;
                return [
                    'type'        => $type,
                    'accountName' => $m->real_name ?? '',
                    'accountNo'   => $m->card_no ?? '',
                    'bankName'    => $type === 'bank' ? ($m->bank_name ?? '') : '',
                    'bankBranch'  => $type === 'bank' ? ($m->open_bank ?? '') : '',
                    'qrCodeUrl'   => $m->code_img ? (str_starts_with($m->code_img, 'http') ? $m->code_img : config('app.url') . '/' . ltrim($m->code_img, '/')) : '',
                ];
            })->values()->all();
        }

        // 付款人/收款人真实姓名（方便对账）
        $merchantObj = OtcMerchant::find($order->merchant_id);
        $data['merchantRealName'] = $merchantObj ? ($merchantObj->real_name ?: '') : '';
        $data['buyerName'] = $order->buyer_name ?: '';
        $data['sellerName'] = $order->seller_name ?: '';

        // 付款方真实姓名（核心对账字段）
        if ($order->order_type === EscrowOrder::TYPE_BUY) {
            if ($order->source === 'forex') {
                $data['payerRealName'] = $order->buyer_name ?: '';
            } else {
                $memberUser = $order->member_id > 0 ? \App\Models\User::where('user_id', $order->member_id)->first() : null;
                $memberPayment = $order->member_id > 0 ? DB::table('user_payments')->where('user_id', $order->member_id)->whereNotNull('real_name')->first() : null;
                $data['payerRealName'] = $memberPayment ? ($memberPayment->real_name ?: '') : '';
            }
            $data['receiverRealName'] = $data['merchantRealName'];
        } else {
            $data['payerRealName'] = $data['merchantRealName'];
            if ($order->source === 'forex') {
                $data['receiverRealName'] = $order->seller_name ?: '';
            } else {
                $memberPayment = $order->member_id > 0 ? DB::table('user_payments')->where('user_id', $order->member_id)->whereNotNull('real_name')->first() : null;
                $data['receiverRealName'] = $memberPayment ? ($memberPayment->real_name ?: '') : '';
            }
        }

        // C2C卖U订单: 承兑商需看到会员收款方式（让承兑商知道付到哪）
        if ($isMerchant && $order->order_type === EscrowOrder::TYPE_SELL && $order->source !== 'forex' && $order->member_id > 0) {
            $query = DB::table('user_payments')
                ->where('user_id', $order->member_id)
                ->where('status', 1);
            if ($order->pay_type) {
                $dbPayType = $order->pay_type === 'bank' ? 'bank_card' : $order->pay_type;
                $query->where('pay_type', $dbPayType);
            }
            $allMemberMethods = $query->orderByDesc('is_default')->orderByDesc('id')->get();
            $data['memberPaymentMethods'] = $allMemberMethods->groupBy('pay_type')->map(function ($group) {
                return $group->first();
            })->values()->map(function ($m) {
                $type = $m->pay_type === 'bank_card' ? 'bank' : $m->pay_type;
                return [
                    'type'        => $type,
                    'accountName' => $m->real_name ?? '',
                    'accountNo'   => $m->card_no ?? '',
                    'bankName'    => $type === 'bank' ? ($m->bank_name ?? '') : '',
                    'bankBranch'  => $type === 'bank' ? ($m->open_bank ?? '') : '',
                    'qrCodeUrl'   => $m->code_img ? (str_starts_with($m->code_img, 'http') ? $m->code_img : config('app.url') . '/' . ltrim($m->code_img, '/')) : '',
                ];
            })->values()->all();
        }

        return response()->json([
            'code' => 0,
            'data' => $data,
        ]);
    }

    /**
     * 确认付款
     * POST /api/escrow/order/{id}/confirm-paid
     *
     * 买U订单: member_id 的用户确认付款（买家付CNY）
     * 卖U订单(外汇): merchant 确认付款（承兑商付CNY给会员）
     */
    public function confirmPaid(Request $request, int $id): JsonResponse
    {
        try {
            $userId = auth()->id();
            $merchant = OtcMerchant::where('user_id', $userId)->first();

            $order = EscrowOrder::findOrFail($id);

            $isMember = ($order->member_id === $userId);
            $isMerchant = ($merchant && $order->merchant_id === $merchant->id);

            if (!$isMember && !$isMerchant) {
                throw new \Exception('无权操作此订单');
            }

            // 卖U订单(外汇): 承兑商是付款方
            if ($order->order_type === EscrowOrder::TYPE_SELL && $order->source === 'forex') {
                if (!$isMerchant) {
                    throw new \Exception('外汇卖U订单由承兑商确认付款');
                }
            } else {
                // 买U订单: 买家(member)确认付款
                if (!$isMember) {
                    throw new \Exception('买U订单由买家确认付款');
                }
            }

            if ($request->has('payment_proof') && $request->payment_proof) {
                $order->payment_proof = $request->payment_proof;
                $order->save();
            }

            $this->orderService->confirmPaid($id, (int)$userId);

            return response()->json([
                'code' => 0,
                'message' => '已确认付款',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 取消订单
     * POST /api/escrow/order/{id}/cancel
     *
     * 规则：谁卖U谁不能取消，只有付CNY方可在已锁定阶段取消
     * - TYPE_BUY（会员买U）：会员付CNY → 会员可取消
     * - TYPE_SELL（会员卖U）：承兑商付CNY → 承兑商可取消，会员不能取消
     */
    public function cancel(int $id): JsonResponse
    {
        try {
            $userId = auth()->id();
            $order = EscrowOrder::find($id);

            if (!$order) {
                return response()->json([
                    'code' => 1,
                    'message' => '订单不存在',
                ], 400);
            }

            $merchant = OtcMerchant::where('user_id', $userId)->first();
            $isMember = ($order->member_id === $userId);
            $isMerchant = ($merchant && $order->merchant_id === $merchant->id);

            if (!$isMember && !$isMerchant) {
                return response()->json([
                    'code' => 1,
                    'message' => '无权操作此订单',
                ], 403);
            }

            if ($order->order_type === EscrowOrder::TYPE_BUY) {
                // 买U订单：会员付CNY，承兑商卖U → 只有会员（付CNY方）能取消
                if (!$isMember) {
                    return response()->json([
                        'code' => 1,
                        'message' => '您是卖U方，无法取消订单',
                    ], 403);
                }
            } else {
                // 卖U订单：会员卖U，承兑商付CNY → 只有承兑商（付CNY方）能取消
                if (!$isMerchant) {
                    return response()->json([
                        'code' => 1,
                        'message' => '您是卖U方，无法取消订单',
                    ], 403);
                }
            }

            $this->orderService->cancelOrder($id);

            return response()->json([
                'code' => 0,
                'message' => '订单已取消',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 释放订单（承兑商确认收款）
     * POST /api/escrow/order/{id}/release
     */
    public function release(Request $request, int $id): JsonResponse
    {
        try {
            $user = auth('api')->user();
            $userId = $user->user_id;
            $order = EscrowOrder::findOrFail($id);

            // 验证是承兑商
            if (!$order->merchant || $order->merchant->user_id !== $userId) {
                return response()->json([
                    'code' => 403,
                    'message' => '无权操作',
                ], 403);
            }

            // 验证支付密码
            $payPassword = $request->input('pay_password');
            if (!$payPassword) {
                return response()->json([
                    'code' => 400,
                    'message' => '请输入支付密码',
                ], 400);
            }
            if (!$user->payword || !Hash::check($payPassword, $user->payword)) {
                return response()->json([
                    'code' => 400,
                    'message' => '支付密码错误',
                ], 400);
            }

            $this->orderService->releaseOrder($id);

            return response()->json([
                'code' => 0,
                'message' => '订单已释放',
            ]);
        } catch (\Exception $e) {
            \Log::error('Release order failed', ['order_id' => $id, 'error' => $e->getMessage()]);

            $raw = $e->getMessage();
            if (str_contains($raw, 'BANDWITH_ERROR') || str_contains($raw, 'resource insufficient')) {
                $msg = '链上资源不足（TRX/能量），请联系管理员充值后重试';
            } elseif (str_contains($raw, 'Broadcast failed')) {
                $msg = '链上交易广播失败，请稍后重试或联系管理员处理';
            } elseif (str_contains($raw, '状态不允许')) {
                $msg = $raw;
            } else {
                $msg = '释放失败，请稍后重试或联系管理员处理';
            }

            return response()->json([
                'code' => 1,
                'message' => $msg,
            ], 400);
        }
    }

    /**
     * 发起仲裁
     * POST /api/escrow/order/{id}/arbitration
     */
    public function startArbitration(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'reason' => 'required|string|max:500',
            ]);

            $userId = auth()->id();
            $order = EscrowOrder::findOrFail($id);

            // 验证是订单参与方
            if (!$order->canAccessBy($userId)) {
                return response()->json([
                    'code' => 403,
                    'message' => '无权操作',
                ], 403);
            }

            $this->orderService->startArbitration($id, $request->reason);

            return response()->json([
                'code' => 0,
                'message' => '仲裁已发起',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 申诉未收到付款（承兑商/卖家使用）
     * POST /api/escrow/order/{id}/dispute-not-paid
     */
    public function disputeNotPaid(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'reason' => 'nullable|string|max:500',
            ]);

            $userId = auth()->id();
            $order = EscrowOrder::findOrFail($id);

            // 验证是承兑商/卖家
            if (!$order->merchant || $order->merchant->user_id !== $userId) {
                return response()->json([
                    'code' => 403,
                    'message' => '只有承兑商可以申诉未收到付款',
                ], 403);
            }

            // 验证订单状态（只有在已付款状态才能申诉）
            if ($order->status !== EscrowOrder::STATUS_PAID) {
                return response()->json([
                    'code' => 400,
                    'message' => '订单状态不正确，只有已付款状态的订单可以申诉',
                ], 400);
            }

            // 发起仲裁，标记为"未收到付款"申诉
            $reason = $request->reason ?? '承兑商申诉：未收到付款，未收到资金';
            $this->orderService->startArbitration($id, $reason);

            // 发送系统消息通知买家
            $chatService = app(\App\Services\Escrow\ChatService::class);
            $chatService->sendSystemMessage(
                $id,
                '承兑商申诉：未收到付款，订单已进入仲裁流程，客服将尽快处理'
            );

            return response()->json([
                'code' => 0,
                'message' => '申诉已提交，客服将尽快处理',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
