<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentCommission;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class AgentController extends Controller
{
    /**
     * 获取代理列表
     */
    public function index(Request $request)
    {
        $query = Agent::with('user');

        // 搜索
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->whereHas('user', function($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%");
            })->orWhere('agent_code', 'like', "%{$keyword}%");
        }

        // 筛选状态
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // 排序
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // 分页
        $perPage = $request->get('page_size', 20);
        $agents = $query->paginate($perPage);

        // 格式化数据
        $list = $agents->items();
        foreach ($list as &$agent) {
            // 获取下级数量
            $agent->subordinate_count = DB::table('users')
                ->where('invite_code', $agent->agent_code)
                ->count();

            // 获取累计佣金
            $agent->total_commission = AgentCommission::where('agent_id', $agent->id)
                ->where('status', 'settled')
                ->sum('commission_amount');

            $agent->username = $agent->user->username ?? '';
            $agent->phone = $agent->user->phone ?? '';
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $agents->total(),
                'current_page' => $agents->currentPage(),
                'per_page' => $agents->perPage(),
                'last_page' => $agents->lastPage(),
            ]
        ]);
    }

    /**
     * 获取代理详情
     */
    public function show(Request $request, $id)
    {
        $agent = Agent::with('user')->find($id);

        if (!$agent) {
            return response()->json([
                'code' => 404,
                'message' => '代理不存在',
                'data' => null
            ], 404);
        }

        $agent->subordinate_count = DB::table('users')
            ->where('invite_code', $agent->agent_code)
            ->count();

        $agent->total_commission = AgentCommission::where('agent_id', $agent->id)
            ->where('status', 'settled')
            ->sum('commission_amount');

        $agent->username = $agent->user->username ?? '';
        $agent->phone = $agent->user->phone ?? '';

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $agent
        ]);
    }

    /**
     * 获取佣金配置
     */
    public function getCommissionConfig(Request $request)
    {
        $config = DB::table('system_config')
            ->where('key', 'agent_commission_config')
            ->first();

        $data = $config ? json_decode($config->value, true) : [
            'commission_rate' => 0.1, // 10%
            'settlement_cycle' => 'daily', // daily, weekly, monthly
            'min_withdrawal_amount' => 100,
        ];

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $data
        ]);
    }

    /**
     * 更新佣金配置
     */
    public function updateCommissionConfig(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'commission_rate' => 'required|numeric|min:0|max:1',
            'settlement_cycle' => 'required|in:daily,weekly,monthly',
            'min_withdrawal_amount' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $config = [
            'commission_rate' => $request->commission_rate,
            'settlement_cycle' => $request->settlement_cycle,
            'min_withdrawal_amount' => $request->min_withdrawal_amount,
        ];

        DB::table('system_config')->updateOrInsert(
            ['key' => 'agent_commission_config'],
            [
                'value' => json_encode($config),
                'updated_at' => now(),
            ]
        );

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'agent_commission_config_update',
            "更新代理佣金配置",
            $request,
            null,
            $config
        );

        return response()->json([
            'code' => 0,
            'message' => '配置更新成功',
            'data' => null
        ]);
    }

    /**
     * 获取推广数据
     */
    public function promotionData(Request $request, $id)
    {
        $agent = Agent::find($id);

        if (!$agent) {
            return response()->json([
                'code' => 404,
                'message' => '代理不存在',
                'data' => null
            ], 404);
        }

        // 获取下级列表
        $subordinates = DB::table('users')
            ->where('invite_code', $agent->agent_code)
            ->select('user_id', 'username', 'phone', 'created_at')
            ->get();

        // 获取下级交易数据
        foreach ($subordinates as &$sub) {
            $tradeAmount = DB::table('escrow_orders')
                ->where('user_id', $sub->user_id)
                ->where('status', 'completed')
                ->sum('usdt_amount');

            $commission = AgentCommission::where('agent_id', $id)
                ->where('user_id', $sub->user_id)
                ->sum('commission_amount');

            $sub->total_trade_amount = $tradeAmount;
            $sub->contributed_commission = $commission;
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'agent' => $agent,
                'subordinates' => $subordinates,
                'total_subordinates' => count($subordinates),
            ]
        ]);
    }

    /**
     * 获取提现审核列表
     */
    public function withdrawalList(Request $request)
    {
        $query = DB::table('agent_withdrawals')
            ->join('agents', 'agent_withdrawals.agent_id', '=', 'agents.id')
            ->join('users', 'agents.user_id', '=', 'users.user_id')
            ->select(
                'agent_withdrawals.*',
                'agents.agent_code',
                'users.username',
                'users.phone'
            );

        // 筛选状态
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('agent_withdrawals.status', $request->status);
        }

        // 排序
        $query->orderBy('agent_withdrawals.created_at', 'desc');

        // 分页
        $perPage = $request->get('page_size', 20);
        $page = $request->get('page', 1);
        
        $total = $query->count();
        $list = $query->skip(($page - 1) * $perPage)->take($perPage)->get();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $total,
                'current_page' => $page,
                'per_page' => $perPage,
                'last_page' => ceil($total / $perPage),
            ]
        ]);
    }

    /**
     * 审核提现申请
     */
    public function reviewWithdrawal(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'action' => 'required|in:approve,reject',
            'reason' => 'required_if:action,reject|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $withdrawal = DB::table('agent_withdrawals')->where('id', $id)->first();

        if (!$withdrawal) {
            return response()->json([
                'code' => 404,
                'message' => '提现记录不存在',
                'data' => null
            ], 404);
        }

        if ($withdrawal->status !== 'pending') {
            return response()->json([
                'code' => 400,
                'message' => '该提现申请已处理',
                'data' => null
            ], 400);
        }

        if ($request->action === 'approve') {
            // 审核通过
            DB::table('agent_withdrawals')
                ->where('id', $id)
                ->update([
                    'status' => 'approved',
                    'reviewed_at' => now(),
                    'reviewed_by' => auth('admin')->id(),
                    'updated_at' => now(),
                ]);

            // 扣除代理余额
            DB::table('agents')
                ->where('id', $withdrawal->agent_id)
                ->decrement('available_balance', $withdrawal->amount);

            $message = '提现审核通过';
        } else {
            // 审核拒绝
            DB::table('agent_withdrawals')
                ->where('id', $id)
                ->update([
                    'status' => 'rejected',
                    'reject_reason' => $request->reason,
                    'reviewed_at' => now(),
                    'reviewed_by' => auth('admin')->id(),
                    'updated_at' => now(),
                ]);

            $message = '提现审核拒绝';
        }

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'agent_withdrawal_review',
            "{$message} - 提现ID: {$id}",
            $request,
            (array)$withdrawal,
            null
        );

        return response()->json([
            'code' => 0,
            'message' => $message,
            'data' => null
        ]);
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
            'before_data' => $oldData ? json_encode($oldData) : null,
            'after_data' => $newData ? json_encode($newData) : null,
            'result' => 'success',
            'created_at' => now(),
        ]);
    }
}
