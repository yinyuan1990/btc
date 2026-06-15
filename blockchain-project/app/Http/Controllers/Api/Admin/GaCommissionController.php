<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\GaCommissionSummary;
use App\Models\Escrow\GaCommissionLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GaCommissionController extends Controller
{
    /**
     * 总代理佣金汇总列表
     */
    public function summaryList(Request $request): JsonResponse
    {
        $keyword = $request->input('keyword');
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 20);

        $query = GaCommissionSummary::with(['merchant.user']);

        if ($keyword) {
            $query->whereHas('user', function ($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }

        $total = $query->count();
        $list = $query->orderByDesc('unpaid')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get()
            ->map(function ($s) {
                $user = $s->merchant && $s->merchant->user ? $s->merchant->user : null;
                return [
                    'id' => $s->id,
                    'merchant_id' => $s->merchant_id,
                    'user_id' => $s->user_id,
                    'username' => $user->username ?? '-',
                    'phone' => $user->phone ?? '-',
                    'total_earned' => $s->total_earned,
                    'total_paid' => $s->total_paid,
                    'unpaid' => $s->unpaid,
                    'updated_at' => $s->updated_at ? $s->updated_at->format('Y-m-d H:i:s') : null,
                ];
            });

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * 某个总代理的佣金明细
     */
    public function detail(Request $request, $merchantId): JsonResponse
    {
        $page = (int) $request->input('page', 1);
        $perPage = (int) $request->input('per_page', 20);
        $type = $request->input('type');

        $query = GaCommissionLog::where('merchant_id', $merchantId)
            ->orderByDesc('id');

        if ($type) {
            $query->where('type', $type);
        }

        $total = $query->count();
        $list = $query->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'order_id' => $log->order_id,
                    'order_no' => $log->order_no,
                    'amount' => $log->amount,
                    'type' => $log->type,
                    'remark' => $log->remark,
                    'created_at' => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : null,
                ];
            });

        $summary = GaCommissionSummary::where('merchant_id', $merchantId)->first();

        return response()->json([
            'code' => 0,
            'data' => [
                'summary' => $summary ? [
                    'total_earned' => $summary->total_earned,
                    'total_paid' => $summary->total_paid,
                    'unpaid' => $summary->unpaid,
                ] : null,
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * 发放佣金（手动操作）
     */
    public function pay(Request $request): JsonResponse
    {
        $request->validate([
            'merchant_id' => 'required|integer',
            'amount' => 'required|numeric|min:0.000001',
            'remark' => 'nullable|string|max:500',
        ]);

        $merchantId = $request->input('merchant_id');
        $payAmount = $request->input('amount');
        $remark = $request->input('remark', '后台手动发放');

        return DB::transaction(function () use ($merchantId, $payAmount, $remark) {
            $summary = GaCommissionSummary::where('merchant_id', $merchantId)->lockForUpdate()->first();

            if (!$summary) {
                return response()->json(['code' => 1, 'message' => '该总代理无佣金记录'], 400);
            }

            if (bccomp($payAmount, $summary->unpaid, 6) > 0) {
                return response()->json([
                    'code' => 1,
                    'message' => "发放金额({$payAmount})不能超过待发放余额({$summary->unpaid})",
                ], 400);
            }

            GaCommissionLog::create([
                'merchant_id' => $merchantId,
                'user_id' => $summary->user_id,
                'amount' => $payAmount,
                'type' => 'pay',
                'remark' => $remark,
            ]);

            $summary->increment('total_paid', $payAmount);
            $summary->decrement('unpaid', $payAmount);

            return response()->json([
                'code' => 0,
                'message' => '发放成功',
                'data' => [
                    'total_paid' => bcadd($summary->total_paid, '0', 6),
                    'unpaid' => bcsub($summary->unpaid, '0', 6),
                ],
            ]);
        });
    }
}
