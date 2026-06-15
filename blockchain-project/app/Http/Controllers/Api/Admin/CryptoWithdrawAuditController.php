<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CryptoWithdrawAuditController extends ApiController
{
    /**
     * 获取提币审核列表
     */
    public function list(Request $request)
    {
        $query = DB::table('usdt_withdrawals as w')
            ->leftJoin('users as u', 'w.user_id', '=', 'u.id')
            ->select(
                'w.*',
                'u.username',
                'u.phone'
            )
            ->orderBy('w.created_at', 'desc');

        // 状态筛选
        if ($request->filled('status')) {
            $query->where('w.status', $request->status);
        }

        // 分页
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);
        $offset = ($page - 1) * $pageSize;

        $total = $query->count();
        $list = $query->offset($offset)->limit($pageSize)->get();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
            ],
        ]);
    }

    /**
     * 审核提币申请
     */
    public function review(Request $request, $id)
    {
        if ($vr = $this->verifyField($request->all(), [
            'action' => 'required|in:approve,reject',
            'reject_reason' => 'required_if:action,reject',
        ])) return $vr;

        $admin = $request->user('admin');

        $withdrawal = DB::table('usdt_withdrawals')->where('id', $id)->first();

        if (!$withdrawal) {
            return response()->json(['code' => 404, 'message' => '提币记录不存在'], 404);
        }

        if ($withdrawal->status != 0) {
            return response()->json(['code' => 400, 'message' => '该提币申请已处理'], 400);
        }

        DB::beginTransaction();
        try {
            if ($request->action === 'reject') {
                DB::table('usdt_withdrawals')->where('id', $id)->update([
                    'status' => 4,
                    'reject_reason' => $request->reject_reason,
                    'admin_id' => $admin->id,
                    'reviewed_at' => now(),
                    'updated_at' => now(),
                ]);

                // 退回余额：承兑商退回 deposit_amount，普通用户退回 usdt_balance
                $merchant = DB::table('otc_merchants')->where('user_id', $withdrawal->user_id)->first();
                if ($merchant) {
                    DB::table('otc_merchants')->where('id', $merchant->id)
                        ->increment('deposit_amount', $withdrawal->amount);
                    $sellListing = \App\Models\Escrow\MerchantListing::where('merchant_id', $merchant->id)
                        ->where('type', \App\Models\Escrow\MerchantListing::TYPE_SELL)
                        ->where('status', 1)->first();
                    if ($sellListing) {
                        $sellListing->available_amount = bcadd((string) $sellListing->available_amount, (string) $withdrawal->amount, 6);
                        $sellListing->save();
                    }
                } else {
                    DB::table('users')->where('id', $withdrawal->user_id)
                        ->increment('usdt_balance', $withdrawal->amount);
                }
            } else {
                // 批准：自动执行链上 USDT 转账
                $blockchain = \App\Services\Blockchain\BlockchainServiceFactory::create();
                $txHash = $blockchain->transferUsdt($withdrawal->to_address, $withdrawal->actual_amount);

                DB::table('usdt_withdrawals')->where('id', $id)->update([
                    'status' => 3,
                    'txid' => $txHash,
                    'admin_id' => $admin->id,
                    'reviewed_at' => now(),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::commit();

            $msg = $request->action === 'approve' ? '已批准，链上转账已发起' : '已拒绝，余额已退回';
            return response()->json(['code' => 0, 'message' => $msg]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'code' => 500,
                'message' => '操作失败：' . $e->getMessage(),
            ], 500);
        }
    }
}
