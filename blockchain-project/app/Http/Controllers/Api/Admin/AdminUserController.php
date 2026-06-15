<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * 运营后台 - 管理员管理控制器
 */
class AdminUserController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    /**
     * 管理员列表
     */
    public function list(Request $request): JsonResponse
    {
        $query = Admin::orderByDesc('created_at');

        if ($request->has('status') && $request->status !== '') {
            $query->where('status', $request->status);
        }
        if ($request->has('role') && $request->role !== '') {
            $query->where('role', $request->role);
        }
        if ($request->has('keyword') && $request->keyword) {
            $query->where('username', 'like', '%' . $request->keyword . '%');
        }

        $admins = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $admins->items(),
                'total' => $admins->total(),
                'current_page' => $admins->currentPage(),
                'per_page' => $admins->perPage(),
            ],
        ]);
    }

    /**
     * 创建子账号（仅超级管理员）
     */
    public function create(Request $request): JsonResponse
    {
        $current = auth('admin')->user();
        if ($current->role !== 'super_admin') {
            return response()->json(['code' => 403, 'message' => '仅超级管理员可操作'], 403);
        }

        $validator = Validator::make($request->all(), [
            'username' => 'required|string|min:4|max:20|unique:admins,username',
            'password' => 'required|string|min:8|max:16',
        ], [
            'username.required' => '请输入用户名',
            'username.min' => '用户名至少4位',
            'username.unique' => '用户名已存在',
            'password.required' => '请输入密码',
            'password.min' => '密码至少8位',
        ]);
        if ($validator->fails()) {
            return response()->json(['code' => 1, 'message' => $validator->errors()->first()], 400);
        }

        $admin = Admin::create([
            'username' => $request->username,
            'password' => bcrypt($request->password),
            'role' => 'sub_admin',
            'permissions' => [],
            'status' => 1,
            'two_factor_enabled' => false,
        ]);

        return response()->json(['code' => 0, 'message' => '创建成功', 'data' => $admin]);
    }

    /**
     * 重置子账号密码（仅超级管理员）
     */
    public function resetPassword(int $id, Request $request): JsonResponse
    {
        $current = auth('admin')->user();
        if ($current->role !== 'super_admin') {
            return response()->json(['code' => 403, 'message' => '仅超级管理员可操作'], 403);
        }

        $admin = Admin::findOrFail($id);
        if ($admin->role === 'super_admin') {
            return response()->json(['code' => 1, 'message' => '不能重置超级管理员密码'], 400);
        }

        $validator = Validator::make($request->all(), [
            'password' => 'required|string|min:8|max:16',
        ]);
        if ($validator->fails()) {
            return response()->json(['code' => 1, 'message' => $validator->errors()->first()], 400);
        }

        $admin->password = bcrypt($request->password);
        $admin->save();

        return response()->json(['code' => 0, 'message' => '密码已重置']);
    }

    /**
     * 删除子账号（仅超级管理员）
     */
    public function destroy(int $id): JsonResponse
    {
        $current = auth('admin')->user();
        if ($current->role !== 'super_admin') {
            return response()->json(['code' => 403, 'message' => '仅超级管理员可操作'], 403);
        }

        $admin = Admin::findOrFail($id);
        if ($admin->role === 'super_admin') {
            return response()->json(['code' => 1, 'message' => '不能删除超级管理员'], 400);
        }
        if ($admin->id === $current->id) {
            return response()->json(['code' => 1, 'message' => '不能删除自己'], 400);
        }

        $admin->delete();
        return response()->json(['code' => 0, 'message' => '已删除']);
    }

    /**
     * 管理员详情
     * GET /api/admin/admin-user/{id}
     */
    public function detail(int $id): JsonResponse
    {
        $admin = Admin::findOrFail($id);

        return response()->json([
            'code' => 0,
            'data' => $admin,
        ]);
    }

    /**
     * 审核通过
     * POST /api/admin/admin-user/{id}/approve
     */
    public function approve(int $id): JsonResponse
    {
        $admin = Admin::findOrFail($id);

        if ($admin->status == 1) {
            return response()->json([
                'code' => 1,
                'message' => '该管理员已经是启用状态',
            ], 400);
        }

        $admin->status = 1;
        $admin->save();

        return response()->json([
            'code' => 0,
            'message' => '审核通过',
        ]);
    }

    /**
     * 审核拒绝
     * POST /api/admin/admin-user/{id}/reject
     */
    public function reject(int $id, Request $request): JsonResponse
    {
        $admin = Admin::findOrFail($id);

        if ($admin->status == 2) {
            return response()->json([
                'code' => 1,
                'message' => '该管理员已经是拒绝状态',
            ], 400);
        }

        $admin->status = 2; // 2=拒绝
        $admin->save();

        return response()->json([
            'code' => 0,
            'message' => '已拒绝',
        ]);
    }

    /**
     * 切换状态（启用/禁用）
     * POST /api/admin/admin-user/{id}/toggle-status
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $currentAdmin = auth()->user();
        $admin = Admin::findOrFail($id);

        // 不能禁用自己
        if ($admin->id == $currentAdmin->id) {
            return response()->json([
                'code' => 1,
                'message' => '不能禁用自己',
            ], 400);
        }

        // 只有超级管理员可以操作
        if ($currentAdmin->role !== 'super_admin') {
            return response()->json([
                'code' => 403,
                'message' => '只有超级管理员可以操作',
            ], 403);
        }

        $admin->status = $admin->status == 1 ? 0 : 1;
        $admin->save();

        return response()->json([
            'code' => 0,
            'message' => $admin->status == 1 ? '已启用' : '已禁用',
            'data' => [
                'status' => $admin->status,
            ],
        ]);
    }

    /**
     * 更新角色
     * PUT /api/admin/admin-user/{id}/role
     */
    public function updateRole(int $id, Request $request): JsonResponse
    {
        $currentAdmin = auth()->user();
        $admin = Admin::findOrFail($id);

        // 只有超级管理员可以操作
        if ($currentAdmin->role !== 'super_admin') {
            return response()->json([
                'code' => 403,
                'message' => '只有超级管理员可以操作',
            ], 403);
        }

        // 不能修改自己的角色
        if ($admin->id == $currentAdmin->id) {
            return response()->json([
                'code' => 1,
                'message' => '不能修改自己的角色',
            ], 400);
        }

        $request->validate([
            'role' => 'required|string|in:super_admin,admin,operator,customer_service',
        ]);

        $admin->role = $request->role;
        $admin->save();

        return response()->json([
            'code' => 0,
            'message' => '角色已更新',
            'data' => [
                'role' => $admin->role,
            ],
        ]);
    }
}
