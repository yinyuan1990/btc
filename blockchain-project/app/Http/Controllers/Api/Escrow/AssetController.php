<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\AssetLog;
use App\Services\Escrow\MemberAssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssetController extends Controller
{
    protected MemberAssetService $assetService;

    public function __construct(MemberAssetService $assetService)
    {
        $this->assetService = $assetService;
    }

    /**
     * 获取资产余额
     * GET /api/escrow/asset/balance
     */
    public function balance(): JsonResponse
    {
        try {
            $userId = auth()->id();
            
            // 检查表是否存在
            if (!\Schema::hasTable('member_assets')) {
                return response()->json([
                    'code' => 0,
                    'message' => 'success',
                    'data' => [
                        'usdtBalance' => '0.000000',
                        'usdtFrozen' => '0.000000',
                        'usdtAvailable' => '0.000000',
                        'cnyBalance' => '0.00',
                        'cnyFrozen' => '0.00',
                        'cnyAvailable' => '0.00',
                    ],
                ]);
            }
            
            $asset = $this->assetService->getAsset($userId);

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'usdtBalance' => $asset->usdt_balance,
                    'usdtFrozen' => $asset->usdt_frozen,
                    'usdtAvailable' => $asset->getAvailableUsdt(),
                    'cnyBalance' => $asset->cny_balance,
                    'cnyFrozen' => $asset->cny_frozen,
                    'cnyAvailable' => $asset->getAvailableCny(),
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('获取资产余额失败: ' . $e->getMessage());
            
            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'usdtBalance' => '0.000000',
                    'usdtFrozen' => '0.000000',
                    'usdtAvailable' => '0.000000',
                    'cnyBalance' => '0.00',
                    'cnyFrozen' => '0.00',
                    'cnyAvailable' => '0.00',
                ],
            ]);
        }
    }

    /**
     * 获取资产变动日志
     * GET /api/escrow/asset/logs
     * 参数: asset_type (usdt/cny/deposit), change_type, page, per_page
     */
    public function logs(Request $request): JsonResponse
    {
        try {
            $userId = auth()->id();
            $assetType = $request->input('asset_type');
            $changeType = $request->input('change_type');
            $page = (int)$request->input('page', 1);
            $pageSize = (int)($request->input('per_page') ?? $request->input('pageSize') ?? 20);

            if (!\Schema::hasTable('asset_logs')) {
                return response()->json([
                    'code' => 0,
                    'data' => ['list' => [], 'total' => 0, 'page' => $page, 'per_page' => $pageSize],
                ]);
            }

            $dateFrom = $request->input('date_from');
            $dateTo = $request->input('date_to');

            $query = AssetLog::where('user_id', $userId)
                ->orderByDesc('id');

            if ($assetType) {
                $upper = strtoupper($assetType);
                if ($upper === 'DEPOSIT') {
                    $query->where('asset_type', 'DEPOSIT');
                } elseif ($upper === 'MEMBER') {
                    $query->whereIn('asset_type', ['USDT', 'CNY']);
                } else {
                    $query->where('asset_type', $upper);
                }
            }

            if ($changeType) {
                $types = array_map('trim', explode(',', strtoupper($changeType)));
                if (count($types) === 1) {
                    $query->where('change_type', $types[0]);
                } else {
                    $query->whereIn('change_type', $types);
                }
            }

            if ($dateFrom) {
                $query->where('created_at', '>=', $dateFrom . ' 00:00:00');
            }
            if ($dateTo) {
                $query->where('created_at', '<=', $dateTo . ' 23:59:59');
            }

            $total = $query->count();
            $logs = $query->skip(($page - 1) * $pageSize)
                ->take($pageSize)
                ->get();

            $changeTypeMap = [
                'ADD' => '增加', 'DEDUCT' => '扣除', 'FREEZE' => '冻结', 'UNFREEZE' => '解冻',
                'DEPOSIT_IN' => '保证金充入', 'DEPOSIT_OUT' => '保证金提取',
                'ORDER_RELEASE' => '订单释放', 'ORDER_RECEIVE' => '订单收入',
                'PROFIT' => '利润分成', 'AGENT_PROFIT' => '代理分润',
            ];

            // 预加载关联订单的 listing_price 和 order_type
            $orderIds = $logs->pluck('order_id')->filter()->unique()->values()->all();
            $orderMap = [];
            if (!empty($orderIds)) {
                $orderMap = \App\Models\Escrow\EscrowOrder::whereIn('id', $orderIds)
                    ->select('id', 'order_type', 'listing_price', 'cny_amount', 'usdt_amount', 'source')
                    ->get()
                    ->keyBy('id')
                    ->all();
            }

            $list = $logs->map(function ($log) use ($changeTypeMap, $orderMap) {
                $displayAmount = $log->amount;
                $changeText = $changeTypeMap[$log->change_type] ?? $log->change_type;
                $remark = $log->remark;
                $order = $log->order_id ? ($orderMap[$log->order_id] ?? null) : null;

                // 承兑商视角：根据订单类型显示 买U收入/卖U支出
                if ($order && in_array($log->change_type, ['ORDER_RELEASE', 'ORDER_RECEIVE', 'PROFIT', 'AGENT_PROFIT'])) {
                    // order_type=1(买U订单): 会员/外汇买U，承兑商卖U → ORDER_RELEASE=卖U支出
                    // order_type=2(卖U订单): 会员/外汇卖U，承兑商买U → ORDER_RECEIVE=买U收入
                    if ($log->change_type === 'ORDER_RELEASE') {
                        $changeText = $order->order_type == 1 ? '卖出' : '买入';
                    } elseif ($log->change_type === 'ORDER_RECEIVE') {
                        $changeText = $order->order_type == 2 ? '买入' : '卖出';
                    } elseif (in_array($log->change_type, ['PROFIT', 'AGENT_PROFIT'])) {
                        $merchantAction = $order->order_type == 1 ? '卖U' : '买U';
                        $changeText = $merchantAction . '利润';
                    }
                }

                // 外汇订单：用挂单汇率重算 USDT 金额
                if ($order && $order->source === 'forex') {
                    if ($order->listing_price && bccomp((string) $order->listing_price, '0', 4) > 0) {
                        if (in_array($log->change_type, ['ORDER_RELEASE', 'ORDER_RECEIVE'])) {
                            $displayAmount = bcdiv((string) $order->cny_amount, (string) $order->listing_price, 6);
                        }
                    }
                }

                return [
                    'id' => $log->id,
                    'user_id' => $log->user_id,
                    'asset_type' => strtolower($log->asset_type),
                    'change_type' => $log->change_type,
                    'change_type_text' => $changeText,
                    'amount' => $displayAmount,
                    'balance_before' => $log->before_balance,
                    'balance_after' => $log->after_balance,
                    'remark' => $remark,
                    'order_id' => $log->order_id,
                    'created_at' => $log->created_at ? $log->created_at->toDateTimeString() : null,
                ];
            });

            return response()->json([
                'code' => 0,
                'data' => [
                    'list' => $list,
                    'total' => $total,
                    'page' => $page,
                    'per_page' => $pageSize,
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('获取资产日志失败: ' . $e->getMessage());

            return response()->json([
                'code' => 0,
                'data' => ['list' => [], 'total' => 0, 'page' => 1, 'per_page' => 20],
            ]);
        }
    }
}
