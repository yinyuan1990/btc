<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PromotionController extends ApiController
{
    /**
     * 获取推广规则
     */
    public function getRules()
    {
        // 从配置中获取推广规则
        $rules = [
            'title' => '推广奖励计划',
            'description' => '邀请好友注册并完成交易，您将获得持续的佣金奖励',
            'levels' => [
                [
                    'level' => 1,
                    'name' => '一级下级',
                    'rate' => '20%',
                    'description' => '直接邀请的用户，获得其交易手续费的20%作为佣金',
                ],
                [
                    'level' => 2,
                    'name' => '二级下级',
                    'rate' => '10%',
                    'description' => '下级用户邀请的用户，获得其交易手续费的10%作为佣金',
                ],
            ],
            'conditions' => [
                '下级用户需完成实名认证',
                '仅计算交易手续费部分',
                '佣金实时到账，可随时提现',
                '最低提现金额：10 USDT',
            ],
        ];

        return $this->successWithData($rules);
    }

    /**
     * 获取推广统计
     */
    public function getStats()
    {
        $user = auth('api')->user();

        // 一级下级数量
        $level1Count = DB::table('user_referrals')
            ->where('referrer_id', $user->id)
            ->count();

        // 二级下级数量
        $level2Count = DB::table('user_referrals as ur1')
            ->join('user_referrals as ur2', 'ur1.user_id', '=', 'ur2.referrer_id')
            ->where('ur1.referrer_id', $user->id)
            ->count();

        // 累计佣金
        $totalCommission = DB::table('commission_records')
            ->where('user_id', $user->id)
            ->sum('amount');

        // 可提现佣金（假设用户有commission_balance字段）
        $availableCommission = $user->commission_balance ?? 0;

        // 本月佣金
        $monthlyCommission = DB::table('commission_records')
            ->where('user_id', $user->id)
            ->whereYear('created_at', date('Y'))
            ->whereMonth('created_at', date('m'))
            ->sum('amount');

        return $this->successWithData([
            'level1Count' => $level1Count,
            'level2Count' => $level2Count,
            'totalCount' => $level1Count + $level2Count,
            'totalCommission' => $totalCommission,
            'availableCommission' => $availableCommission,
            'monthlyCommission' => $monthlyCommission,
            'referralCode' => $user->referral_code ?? strtoupper(substr(md5($user->id), 0, 8)),
        ]);
    }

    /**
     * 获取下级列表
     */
    public function getReferrals(Request $request)
    {
        $user = auth('api')->user();
        $level = $request->input('level', 1); // 1或2

        $query = DB::table('user_referrals as ur')
            ->join('users as u', 'ur.user_id', '=', 'u.id')
            ->select(
                'u.id',
                'u.username',
                'u.phone',
                'u.email',
                'ur.created_at as registered_at'
            );

        if ($level == 1) {
            // 一级下级
            $query->where('ur.referrer_id', $user->id);
        } else {
            // 二级下级
            $query->join('user_referrals as ur2', 'u.id', '=', 'ur2.referrer_id')
                ->where('ur.referrer_id', $user->id);
        }

        // 分页
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);
        $offset = ($page - 1) * $pageSize;

        $total = $query->count();
        $list = $query->orderBy('ur.created_at', 'desc')
            ->offset($offset)
            ->limit($pageSize)
            ->get()
            ->map(function ($item) use ($user) {
                // 获取该下级为我带来的佣金
                $commission = DB::table('commission_records')
                    ->where('user_id', $user->id)
                    ->where('from_user_id', $item->id)
                    ->sum('amount');

                return [
                    'id' => $item->id,
                    'username' => $item->username,
                    'phone' => $item->phone ? substr($item->phone, 0, 3) . '****' . substr($item->phone, -4) : null,
                    'email' => $item->email,
                    'registeredAt' => $item->registered_at,
                    'totalCommission' => $commission,
                ];
            });

        return $this->successWithData([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 获取佣金明细
     */
    public function getCommissions(Request $request)
    {
        $user = auth('api')->user();

        $query = DB::table('commission_records as cr')
            ->leftJoin('users as u', 'cr.from_user_id', '=', 'u.id')
            ->where('cr.user_id', $user->id)
            ->select(
                'cr.id',
                'cr.amount',
                'cr.type',
                'cr.trade_amount',
                'cr.rate',
                'cr.remark',
                'cr.created_at',
                'u.username as from_username'
            );

        // 时间筛选
        if ($request->filled('start_date')) {
            $query->where('cr.created_at', '>=', $request->start_date . ' 00:00:00');
        }
        if ($request->filled('end_date')) {
            $query->where('cr.created_at', '<=', $request->end_date . ' 23:59:59');
        }

        // 分页
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);
        $offset = ($page - 1) * $pageSize;

        $total = $query->count();
        $list = $query->orderBy('cr.created_at', 'desc')
            ->offset($offset)
            ->limit($pageSize)
            ->get();

        return $this->successWithData([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 申请佣金提现
     */
    public function applyWithdraw(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'amount' => 'required|numeric|min:10',
            'to_address' => 'required|string|regex:/^0x[a-fA-F0-9]{40}$/',
        ])) return $vr;

        $user = auth('api')->user();

        // 检查可提现余额
        $availableBalance = $user->commission_balance ?? 0;
        if ($availableBalance < $request->amount) {
            return $this->error('可提现余额不足');
        }

        // 计算手续费（假设固定0.5 USDT）
        $fee = 0.5;
        $actualAmount = $request->amount - $fee;

        if ($actualAmount <= 0) {
            return $this->error('提现金额过小，不足以支付手续费');
        }

        DB::beginTransaction();
        try {
            // 冻结余额
            DB::table('users')->where('id', $user->id)->decrement('commission_balance', $request->amount);

            // 创建提现申请
            $withdrawalId = DB::table('commission_withdrawals')->insertGetId([
                'user_id' => $user->id,
                'amount' => $request->amount,
                'fee' => $fee,
                'actual_amount' => $actualAmount,
                'to_address' => $request->to_address,
                'status' => 0, // 待审核
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::commit();

            return $this->successWithData(['id' => $withdrawalId], '提现申请已提交');
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->error('提现申请失败：' . $e->getMessage());
        }
    }

    /**
     * 获取佣金提现记录
     */
    public function getWithdrawals(Request $request)
    {
        $user = auth('api')->user();

        $query = DB::table('commission_withdrawals')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc');

        // 分页
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);
        $offset = ($page - 1) * $pageSize;

        $total = $query->count();
        $list = $query->offset($offset)->limit($pageSize)->get();

        return $this->successWithData([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
        ]);
    }
}
