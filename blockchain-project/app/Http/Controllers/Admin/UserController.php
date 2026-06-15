<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Escrow\OtcMerchant;
use App\Models\AdminLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;

class UserController extends Controller
{
    /**
     * 获取用户列表
     */
    public function index(Request $request)
    {
        $query = User::query();

        // 搜索
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%")
                  ->orWhere('email', 'like', "%{$keyword}%")
                  ->orWhere('user_id', $keyword);
            });
        }

        // 筛选用户类型
        if ($request->filled('type') && $request->type !== 'all') {
            if ($request->type === 'merchant') {
                $query->where('user_identity', 2);
            } elseif ($request->type === 'member') {
                $query->where('user_identity', 1);
            }
        }

        // 筛选状态
        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'normal') {
                $query->where('status', 1);
            } elseif ($request->status === 'frozen') {
                $query->where('status', 0);
            } elseif ($request->status === 'banned') {
                $query->where('status', 2);
            }
        }

        // 筛选认证等级（KYC状态）- 从 user_auth 表关联查询
        if ($request->filled('kyc_status') && $request->kyc_status !== 'all') {
            if ($request->kyc_status === 'unverified') {
                $query->whereNotExists(function ($q) {
                    $q->select(\DB::raw(1))->from('user_auth')
                      ->whereColumn('user_auth.user_id', 'users.user_id');
                });
            } elseif ($request->kyc_status === 'verified') {
                $query->whereExists(function ($q) {
                    $q->select(\DB::raw(1))->from('user_auth')
                      ->whereColumn('user_auth.user_id', 'users.user_id')
                      ->where('user_auth.status', 2);
                });
            } elseif ($request->kyc_status === 'pending') {
                $query->whereExists(function ($q) {
                    $q->select(\DB::raw(1))->from('user_auth')
                      ->whereColumn('user_auth.user_id', 'users.user_id')
                      ->where('user_auth.status', 1);
                });
            }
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
        $perPage = $request->get('page_size', 20);
        $users = $query->paginate($perPage);

        // 格式化数据：从 user_auth 表获取真实 KYC 状态
        $list = $users->items();
        $userIds = array_map(function ($u) { return $u->user_id; }, $list);
        $authMap = [];
        if (!empty($userIds)) {
            $auths = \DB::table('user_auth')->whereIn('user_id', $userIds)->get();
            foreach ($auths as $a) {
                $authMap[$a->user_id] = $a;
            }
        }

        // 批量获取上级推荐人信息
        $pids = array_filter(array_map(function ($u) { return $u->pid; }, $list));
        $parentMap = [];
        if (!empty($pids)) {
            $parents = User::whereIn('user_id', array_unique($pids))->get(['user_id', 'username', 'phone']);
            foreach ($parents as $p) {
                $parentMap[$p->user_id] = $p;
            }
        }

        foreach ($list as &$user) {
            $user->nickname = $user->username;
            $user->is_merchant = $user->user_identity == 2 ? 1 : 0;

            // user_auth.status: 0=未认证, 1=待审核, 2=已通过, 3=已驳回
            $auth = $authMap[$user->user_id] ?? null;
            $user->kyc_status = $auth ? $auth->status : 0;
            $user->kyc_real_name = $auth ? $auth->real_name : null;

            $user->usdt_balance = '0.00';
            $user->cny_balance = '0.00';
            $user->is_online = Cache::has('user-is-online-' . $user->user_id);

            // 上级推荐人
            $parent = $user->pid ? ($parentMap[$user->pid] ?? null) : null;
            $user->referrer_name = $parent ? $parent->username : null;
            $user->referrer_phone = $parent ? $parent->phone : null;

            // 冻结/封禁信息
            $user->freeze_until = $user->freeze_until;
            $user->freeze_reason = $user->freeze_reason;
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $users->total(),
                'current_page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'last_page' => $users->lastPage(),
            ]
        ]);
    }

    /**
     * 获取用户详情
     */
    public function show($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'code' => 404,
                'message' => '用户不存在',
                'data' => null
            ], 404);
        }

        $userData = $user->toArray();
        $userData['nickname'] = $user->username;
        $userData['is_merchant'] = $user->user_identity == 2 ? 1 : 0;

        // 补充 KYC 信息
        $auth = \DB::table('user_auth')->where('user_id', $user->user_id)->first();
        if ($auth) {
            $kycStatusMap = [0 => '未认证', 1 => '待审核', 2 => '已通过', 3 => '已驳回'];
            $userData['kyc_status'] = $auth->status;
            $userData['kyc_status_text'] = $kycStatusMap[$auth->status] ?? '未知';
            $userData['kyc_real_name'] = $auth->real_name;
            $userData['kyc_id_card'] = $auth->id_card;
            $userData['kyc_id_card_front'] = $auth->id_card_front;
            $userData['kyc_id_card_back'] = $auth->id_card_back;
            $userData['kyc_id_card_hand'] = $auth->id_card_hand;
            $userData['kyc_reason'] = $auth->reason;
            $userData['kyc_created_at'] = $auth->created_at;
        } else {
            $userData['kyc_status'] = 0;
            $userData['kyc_status_text'] = '未认证';
        }

        // 补充承兑商信息
        if ($userData['is_merchant']) {
            $merchant = \App\Models\Escrow\OtcMerchant::where('user_id', $user->user_id)->first();
            if ($merchant) {
                $userData['merchant_name'] = $merchant->real_name;
                $userData['deposit_amount'] = $merchant->deposit_amount;
                $userData['deposit_balance'] = $merchant->deposit_amount;
                $userData['frozen_deposit'] = $merchant->cny_frozen ?? '0.00';
                $userData['merchant_status'] = $merchant->global_switch_status;
                $userData['merchant_orders'] = $merchant->total_trade_count;
                $userData['merchant_amount'] = $merchant->total_trade_amount;
            }
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $userData
        ]);
    }

    /**
     * 冻结用户（有期限）
     */
    public function freeze(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
            'days'   => 'required|integer|min:1|max:3650',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $user = User::find($id);

        if (!$user) {
            return response()->json(['code' => 404, 'message' => '用户不存在', 'data' => null], 404);
        }

        if ($user->status == User::user_status_freeze) {
            return response()->json(['code' => 400, 'message' => '用户已被冻结', 'data' => null], 400);
        }
        if ($user->status == User::user_status_banned) {
            return response()->json(['code' => 400, 'message' => '用户已被封禁', 'data' => null], 400);
        }

        $oldData = $user->toArray();
        $days = (int) $request->days;
        $user->status = User::user_status_freeze;
        $user->freeze_until = Carbon::now()->addDays($days);
        $user->freeze_reason = $request->reason;
        $user->save();

        // 同步冻结承兑商
        OtcMerchant::where('user_id', $user->user_id)
            ->where('status', OtcMerchant::STATUS_ACTIVE)
            ->update([
                'status' => OtcMerchant::STATUS_FROZEN,
                'freeze_until' => $user->freeze_until,
                'global_switch_status' => 0,
            ]);

        $this->logAdminAction(
            auth('admin')->id(),
            'user_freeze',
            "冻结用户 #{$id} {$days}天 - 原因: {$request->reason}",
            $request,
            $oldData,
            $user->toArray()
        );

        return response()->json([
            'code' => 200,
            'message' => "冻结成功，{$days}天后自动解冻",
            'data' => null
        ]);
    }

    /**
     * 封禁用户（永久）
     */
    public function ban(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 400, 'message' => '参数错误', 'data' => $validator->errors()], 400);
        }

        $user = User::find($id);

        if (!$user) {
            return response()->json(['code' => 404, 'message' => '用户不存在', 'data' => null], 404);
        }
        if ($user->status == User::user_status_banned) {
            return response()->json(['code' => 400, 'message' => '用户已被封禁', 'data' => null], 400);
        }

        $oldData = $user->toArray();
        $user->status = User::user_status_banned;
        $user->freeze_until = null;
        $user->freeze_reason = $request->reason;
        $user->save();

        // 同步封禁承兑商
        OtcMerchant::where('user_id', $user->user_id)
            ->whereIn('status', [OtcMerchant::STATUS_ACTIVE, OtcMerchant::STATUS_FROZEN])
            ->update([
                'status' => OtcMerchant::STATUS_BANNED,
                'freeze_until' => null,
                'global_switch_status' => 0,
            ]);

        $this->logAdminAction(
            auth('admin')->id(),
            'user_ban',
            "封禁用户 #{$id} - 原因: {$request->reason}",
            $request,
            $oldData,
            $user->toArray()
        );

        return response()->json([
            'code' => 200,
            'message' => '封禁成功',
            'data' => null
        ]);
    }

    /**
     * 解封用户（解除冻结或封禁）
     */
    public function unfreeze(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json(['code' => 404, 'message' => '用户不存在', 'data' => null], 404);
        }

        if ($user->status == User::user_status_normal) {
            return response()->json(['code' => 400, 'message' => '用户状态正常，无需解封', 'data' => null], 400);
        }

        $oldData = $user->toArray();
        $prevStatus = $user->status;
        $user->status = User::user_status_normal;
        $user->freeze_until = null;
        $user->freeze_reason = null;
        $user->save();

        // 同步解冻/解禁承兑商
        OtcMerchant::where('user_id', $user->user_id)
            ->whereIn('status', [OtcMerchant::STATUS_FROZEN, OtcMerchant::STATUS_BANNED])
            ->update([
                'status' => OtcMerchant::STATUS_ACTIVE,
                'freeze_until' => null,
                'global_switch_status' => 0,
            ]);

        $reason = $request->input('reason', '管理员解封');
        $actionType = $prevStatus == User::user_status_banned ? 'user_unban' : 'user_unfreeze';
        $actionText = $prevStatus == User::user_status_banned ? '解禁' : '解冻';
        $this->logAdminAction(
            auth('admin')->id(),
            $actionType,
            "{$actionText}用户 #{$id} - 原因: {$reason}",
            $request,
            $oldData,
            $user->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '解封成功',
            'data' => null
        ]);
    }

    /**
     * 获取待审核KYC列表
     */
    public function pendingKyc(Request $request)
    {
        // status: 0未认证, 1待审核, 2已通过, 3已驳回
        $query = \DB::table('user_auth')
            ->join('users', 'user_auth.user_id', '=', 'users.user_id')
            ->select(
                'user_auth.auth_id as id',
                'user_auth.user_id',
                'users.username as nickname',
                'users.phone',
                'users.email',
                'user_auth.real_name',
                'user_auth.id_card',
                'user_auth.id_card_front',
                'user_auth.id_card_back',
                'user_auth.id_card_hand',
                'user_auth.status',
                'user_auth.reason as reject_reason',
                'user_auth.created_at',
                'user_auth.updated_at'
            );

        // 按状态筛选：不传status则默认只查待审核
        if ($request->has('status') && $request->status !== '' && $request->status !== null) {
            if ($request->status === 'all') {
                $query->whereIn('user_auth.status', [1, 2, 3]);
            } else {
                $query->where('user_auth.status', (int) $request->status);
            }
        } else {
            $query->where('user_auth.status', 1);
        }

        // 筛选用户身份
        if ($request->has('user_identity')) {
            $query->where('users.user_identity', $request->user_identity);
        }

        // 排序
        $query->orderBy('user_auth.created_at', 'desc');

        // 分页
        $perPage = $request->get('page_size', 20);
        $page = $request->get('page', 1);
        
        // 手动分页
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
     * 获取待审核承兑商列表
     */
    public function pendingMerchants(Request $request)
    {
        // user_identity: 1=普通用户, 2=承兑商
        // 这里假设待审核的承兑商user_identity为某个特定值
        $query = User::where('user_identity', 2)
                     ->where('status', 0); // 假设status=0表示待审核

        // 排序
        $query->orderBy('created_at', 'desc');

        // 分页
        $perPage = $request->get('page_size', 20);
        $page = $request->get('page', 1);
        $users = $query->paginate($perPage, ['*'], 'page', $page);

        // 格式化数据
        $list = $users->items();
        foreach ($list as &$user) {
            $user->nickname = $user->username;
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $users->total(),
                'current_page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'last_page' => $users->lastPage(),
            ]
        ]);
    }

    /**
     * 获取承兑商列表（所有承兑商）
     */
    public function merchantList(Request $request)
    {
        $query = User::where('user_identity', 2);

        // 搜索
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%")
                  ->orWhere('email', 'like', "%{$keyword}%");
            });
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
        $page = $request->get('page', 1);
        $merchants = $query->paginate($perPage, ['*'], 'page', $page);

        // 格式化数据
        $list = $merchants->items();
        foreach ($list as &$user) {
            $user->nickname = $user->username;
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $merchants->total(),
                'current_page' => $merchants->currentPage(),
                'per_page' => $merchants->perPage(),
                'last_page' => $merchants->lastPage(),
            ]
        ]);
    }

    /**
     * 切换承兑商冻结状态
     */
    public function toggleMerchantFreeze(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'code' => 404,
                'message' => '用户不存在',
                'data' => null
            ], 404);
        }

        if ($user->user_identity != 2) {
            return response()->json([
                'code' => 400,
                'message' => '该用户不是承兑商',
                'data' => null
            ], 400);
        }

        $oldData = $user->toArray();
        $newStatus = $user->status == 1 ? 0 : 1;
        $user->status = $newStatus;
        $user->save();

        // 记录操作日志
        $action = $newStatus == 0 ? 'merchant_freeze' : 'merchant_unfreeze';
        $content = $newStatus == 0 ? "冻结承兑商 #{$id}" : "解封承兑商 #{$id}";
        
        $this->logAdminAction(
            auth('admin')->id(),
            $action,
            $content,
            $request,
            $oldData,
            $user->toArray()
        );

        return response()->json([
            'code' => 200,
            'message' => $newStatus == 0 ? '冻结成功' : '解封成功',
            'data' => null
        ]);
    }

    /**
     * 承兑商审核通过
     */
    public function approveMerchant(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'code' => 404,
                'message' => '用户不存在',
                'data' => null
            ], 404);
        }

        if ($user->user_identity != 2) {
            return response()->json([
                'code' => 400,
                'message' => '该用户不是承兑商',
                'data' => null
            ], 400);
        }

        $oldData = $user->toArray();
        $user->status = 1; // 审核通过
        $user->save();

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'merchant_approve',
            "承兑商审核通过 - 用户 #{$id}",
            $request,
            $oldData,
            $user->toArray()
        );

        return response()->json([
            'code' => 200,
            'message' => '审核通过',
            'data' => null
        ]);
    }

    /**
     * 承兑商审核拒绝
     */
    public function rejectMerchant(Request $request, $id)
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

        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'code' => 404,
                'message' => '用户不存在',
                'data' => null
            ], 404);
        }

        if ($user->user_identity != 2) {
            return response()->json([
                'code' => 400,
                'message' => '该用户不是承兑商',
                'data' => null
            ], 400);
        }

        // 更新OtcMerchant表的状态为拒绝
        $merchant = \App\Models\Escrow\OtcMerchant::where('user_id', $user->user_id)->first();
        if ($merchant) {
            $merchant->status = \App\Models\Escrow\OtcMerchant::STATUS_REJECTED;
            $merchant->admin_note = $request->reason;
            $merchant->save();
        }

        $oldData = $user->toArray();
        $user->save();

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'merchant_reject',
            "承兑商审核拒绝 - 用户 #{$id} - 原因: {$request->reason}",
            $request,
            $oldData,
            $user->toArray()
        );

        return response()->json([
            'code' => 200,
            'message' => '审核拒绝',
            'data' => null
        ]);
    }

    /**
     * KYC审核通过
     */
    public function approveKyc(Request $request, $id)
    {
        $userAuth = \DB::table('user_auth')->where('auth_id', $id)->first();

        if (!$userAuth) {
            return response()->json([
                'code' => 404,
                'message' => 'KYC记录不存在',
                'data' => null
            ], 404);
        }

        if ($userAuth->status != 1) {
            return response()->json([
                'code' => 400,
                'message' => 'KYC状态不正确',
                'data' => null
            ], 400);
        }

        \DB::table('user_auth')
            ->where('auth_id', $id)
            ->update([
                'status' => 2,
                'updated_at' => now(),
            ]);

        \DB::table('users')
            ->where('user_id', $userAuth->user_id)
            ->update([
                'user_auth_level' => 2,
                'updated_at' => now(),
            ]);

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'kyc_approve',
            "KYC审核通过 - 用户ID: {$userAuth->user_id}",
            $request,
            (array)$userAuth,
            null
        );

        return response()->json([
            'code' => 0,
            'message' => '审核通过',
            'data' => null
        ]);
    }

    /**
     * KYC审核拒绝
     */
    public function rejectKyc(Request $request, $id)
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

        $userAuth = \DB::table('user_auth')->where('auth_id', $id)->first();

        if (!$userAuth) {
            return response()->json([
                'code' => 404,
                'message' => 'KYC记录不存在',
                'data' => null
            ], 404);
        }

        if ($userAuth->status != 1) {
            return response()->json([
                'code' => 400,
                'message' => 'KYC状态不正确',
                'data' => null
            ], 400);
        }

        \DB::table('user_auth')
            ->where('auth_id', $id)
            ->update([
                'status' => 3,
                'reason' => $request->reason,
                'updated_at' => now(),
            ]);

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'kyc_reject',
            "KYC审核拒绝 - 用户ID: {$userAuth->user_id} - 原因: {$request->reason}",
            $request,
            (array)$userAuth,
            null
        );

        return response()->json([
            'code' => 0,
            'message' => '审核拒绝',
            'data' => null
        ]);
    }

    /**
     * 导出用户列表
     */
    public function export(Request $request)
    {
        $query = User::query();

        // 应用筛选条件（与index方法相同）
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%")
                  ->orWhere('email', 'like', "%{$keyword}%")
                  ->orWhere('user_id', $keyword);
            });
        }

        if ($request->filled('type') && $request->type !== 'all') {
            if ($request->type === 'merchant') {
                $query->where('user_identity', 2);
            } elseif ($request->type === 'member') {
                $query->where('user_identity', 1);
            }
        }

        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'normal') {
                $query->where('status', 1);
            } elseif ($request->status === 'frozen') {
                $query->where('status', 0);
            }
        }

        if ($request->filled('kyc_status') && $request->kyc_status !== 'all') {
            if ($request->kyc_status === 'unverified') {
                $query->where('user_auth_level', 0);
            } elseif ($request->kyc_status === 'verified') {
                $query->where('user_auth_level', 2);
            } elseif ($request->kyc_status === 'pending') {
                $query->where('user_auth_level', 1);
            }
        }

        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        // 获取所有数据
        $users = $query->orderBy('created_at', 'desc')->get();

        // 获取所有用户的KYC状态（从user_auth表）
        $userIds = $users->pluck('user_id')->toArray();
        $userAuthMap = [];
        if (!empty($userIds)) {
            $userAuths = \DB::table('user_auth')
                ->whereIn('user_id', $userIds)
                ->get();
            foreach ($userAuths as $auth) {
                $userAuthMap[$auth->user_id] = $auth;
            }
        }

        // 生成CSV
        $filename = 'users_' . date('YmdHis') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function() use ($users, $userAuthMap) {
            $file = fopen('php://output', 'w');
            
            // 添加BOM以支持Excel正确显示中文
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // 写入表头
            fputcsv($file, [
                '用户ID',
                '用户名',
                '手机号',
                '邮箱',
                '用户类型',
                'KYC状态',
                '真实姓名',
                '身份证号',
                '账号状态',
                '注册时间',
                '最后登录时间',
            ]);

            // 写入数据
            foreach ($users as $user) {
                // 从user_auth表获取KYC状态
                $kycStatus = '未认证';
                $realName = '';
                $idCard = '';
                
                if (isset($userAuthMap[$user->user_id])) {
                    $auth = $userAuthMap[$user->user_id];
                    $realName = $auth->real_name ?? '';
                    $idCard = $auth->id_card ?? '';
                    
                    // status: 0未认证, 1待审核, 2已通过, 3已驳回
                    switch ($auth->status) {
                        case 0:
                            $kycStatus = '未认证';
                            break;
                        case 1:
                            $kycStatus = '待审核';
                            break;
                        case 2:
                            $kycStatus = '已认证';
                            break;
                        case 3:
                            $kycStatus = '已驳回';
                            break;
                        default:
                            $kycStatus = '未认证';
                    }
                }
                
                fputcsv($file, [
                    $user->user_id,
                    $user->username,
                    $user->phone,
                    $user->email,
                    $user->user_identity == 2 ? '承兑商' : '普通用户',
                    $kycStatus,
                    $realName,
                    $idCard,
                    $user->status == 1 ? '正常' : '冻结',
                    $user->created_at,
                    $user->last_login_time,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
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
