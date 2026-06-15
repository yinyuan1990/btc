<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FundFlowController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    public function list(Request $request): JsonResponse
    {
        $query = EscrowOrder::with([
                'member:user_id,username,phone',
                'merchant.user:user_id,username,phone',
                'forexPlatform:id,name',
            ])
            ->whereIn('status', [
                EscrowOrder::STATUS_LOCKED,
                EscrowOrder::STATUS_PAID,
                EscrowOrder::STATUS_COMPLETED,
                EscrowOrder::STATUS_CANCELLED,
                EscrowOrder::STATUS_ARBITRATING,
            ])
            ->orderByDesc('created_at');

        if ($request->filled('order_type')) {
            $query->where('order_type', $request->order_type);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('source')) {
            $query->where('source', $request->source);
        }
        if ($request->filled('order_no')) {
            $query->where('order_no', 'like', '%' . $request->order_no . '%');
        }
        if ($request->filled('merchant_keyword')) {
            $keyword = $request->merchant_keyword;
            $query->whereHas('merchant.user', function ($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }
        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }

        $perPage = (int) $request->input('per_page', 20);
        $paginated = $query->paginate($perPage);

        $items = $paginated->getCollection()->map(function ($order) {
            $merchantUser = $order->merchant->user ?? null;
            $memberUser = $order->member ?? null;

            $isBuy = $order->order_type === EscrowOrder::TYPE_BUY;
            $isForex = $order->source === 'forex';

            if ($isBuy) {
                $fromLabel = '承兑商保证金';
                $toLabel = $isForex ? '外汇平台(' . ($order->forexPlatform->name ?? '未知') . ')' : '会员(' . ($memberUser->username ?? '未知') . ')';
            } else {
                $fromLabel = $isForex ? '外汇平台(' . ($order->forexPlatform->name ?? '未知') . ')' : '会员(' . ($memberUser->username ?? '未知') . ')';
                $toLabel = '承兑商保证金';
            }

            return [
                'id'             => $order->id,
                'order_no'       => $order->order_no,
                'forex_order_id' => $order->forex_order_id,
                'order_type'     => $order->order_type,
                'source'         => $order->source,
                'status'         => $order->status,
                'usdt_amount'    => $order->usdt_amount,
                'cny_amount'     => $order->cny_amount,
                'price'          => $order->price,
                'fee'            => $order->fee,
                'actual_amount'  => $order->actual_amount,
                'from_label'     => $fromLabel,
                'to_label'       => $toLabel,
                'merchant_name'  => $merchantUser->username ?? '-',
                'member_name'    => $memberUser->username ?? '-',
                'platform_name'  => $order->forexPlatform->name ?? '-',
                'chain_tx_hash'  => $order->chain_tx_hash,
                'created_at'     => $order->created_at ? $order->created_at->format('Y-m-d H:i:s') : null,
                'completed_at'   => $order->completed_at ? $order->completed_at->format('Y-m-d H:i:s') : null,
            ];
        });

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list'  => $items,
                'total' => $paginated->total(),
            ],
        ]);
    }

    public function stats(Request $request): JsonResponse
    {
        $baseQuery = EscrowOrder::query();

        if ($request->filled('date_from')) {
            $baseQuery->where('created_at', '>=', $request->date_from . ' 00:00:00');
        }
        if ($request->filled('date_to')) {
            $baseQuery->where('created_at', '<=', $request->date_to . ' 23:59:59');
        }

        $completed = (clone $baseQuery)->where('status', EscrowOrder::STATUS_COMPLETED);

        $buyStats = (clone $completed)->where('order_type', EscrowOrder::TYPE_BUY)->selectRaw('
            COUNT(*) as count,
            COALESCE(SUM(usdt_amount), 0) as usdt_total,
            COALESCE(SUM(cny_amount), 0) as cny_total,
            COALESCE(SUM(fee), 0) as fee_total
        ')->first();

        $sellStats = (clone $completed)->where('order_type', EscrowOrder::TYPE_SELL)->selectRaw('
            COUNT(*) as count,
            COALESCE(SUM(usdt_amount), 0) as usdt_total,
            COALESCE(SUM(cny_amount), 0) as cny_total,
            COALESCE(SUM(fee), 0) as fee_total
        ')->first();

        $forexBuyStats = (clone $completed)->where('order_type', EscrowOrder::TYPE_BUY)->where('source', 'forex')->selectRaw('
            COUNT(*) as count, COALESCE(SUM(usdt_amount), 0) as usdt_total, COALESCE(SUM(cny_amount), 0) as cny_total
        ')->first();

        $forexSellStats = (clone $completed)->where('order_type', EscrowOrder::TYPE_SELL)->where('source', 'forex')->selectRaw('
            COUNT(*) as count, COALESCE(SUM(usdt_amount), 0) as usdt_total, COALESCE(SUM(cny_amount), 0) as cny_total
        ')->first();

        $c2cBuyStats = (clone $completed)->where('order_type', EscrowOrder::TYPE_BUY)->where('source', '!=', 'forex')->selectRaw('
            COUNT(*) as count, COALESCE(SUM(usdt_amount), 0) as usdt_total, COALESCE(SUM(cny_amount), 0) as cny_total
        ')->first();

        $c2cSellStats = (clone $completed)->where('order_type', EscrowOrder::TYPE_SELL)->where('source', '!=', 'forex')->selectRaw('
            COUNT(*) as count, COALESCE(SUM(usdt_amount), 0) as usdt_total, COALESCE(SUM(cny_amount), 0) as cny_total
        ')->first();

        $pendingCount = (clone $baseQuery)->whereIn('status', [
            EscrowOrder::STATUS_LOCKED,
            EscrowOrder::STATUS_PAID,
            EscrowOrder::STATUS_ARBITRATING,
        ])->count();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'buy'  => $buyStats,
                'sell' => $sellStats,
                'forex_buy'  => $forexBuyStats,
                'forex_sell' => $forexSellStats,
                'c2c_buy'    => $c2cBuyStats,
                'c2c_sell'   => $c2cSellStats,
                'pending_count' => $pendingCount,
            ],
        ]);
    }
}
