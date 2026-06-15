<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use Illuminate\Http\Request;

class LogController extends Controller
{
    /**
     * 获取操作日志列表
     */
    public function index(Request $request)
    {
        $query = AdminLog::with('admin:id,username');

        // 搜索
        if ($request->has('keyword')) {
            $keyword = $request->keyword;
            $query->where(function($q) use ($keyword) {
                $q->where('content', 'like', "%{$keyword}%")
                  ->orWhere('ip', 'like', "%{$keyword}%");
            });
        }

        // 筛选操作类型
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        // 筛选管理员
        if ($request->filled('admin_id')) {
            $query->where('admin_id', $request->admin_id);
        }

        // 筛选用户ID（从content字段中搜索）
        if ($request->filled('user_id')) {
            $userId = $request->user_id;
            $query->where(function($q) use ($userId) {
                $q->where('content', 'like', "%用户 #{$userId}%")
                  ->orWhere('content', 'like', "%用户ID: {$userId}%")
                  ->orWhere('content', 'like', "%user_id: {$userId}%");
            });
        }

        // 筛选日期范围
        if ($request->filled('start_date')) {
            $query->where('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
        }

        // 排序
        $query->orderBy('created_at', 'desc');

        // 分页
        $perPage = $request->get('page_size', 20);
        $page = $request->get('page', 1);
        $logs = $query->paginate($perPage, ['*'], 'page', $page);

        // 格式化数据
        $list = $logs->items();
        foreach ($list as &$log) {
            $log->admin_name = $log->admin ? $log->admin->username : '未知';
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $logs->total(),
                'current_page' => $logs->currentPage(),
                'per_page' => $logs->perPage(),
                'last_page' => $logs->lastPage(),
            ]
        ]);
    }

    /**
     * 获取日志详情
     */
    public function show($id)
    {
        $log = AdminLog::with('admin:id,username')->find($id);

        if (!$log) {
            return response()->json([
                'code' => 404,
                'message' => '日志不存在',
                'data' => null
            ], 404);
        }

        // 解析JSON数据
        $log->before_data = $log->before_data ? json_decode($log->before_data, true) : null;
        $log->after_data = $log->after_data ? json_decode($log->after_data, true) : null;
        $log->admin_name = $log->admin ? $log->admin->username : '未知';

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $log
        ]);
    }

    /**
     * 导出日志
     */
    public function export(Request $request)
    {
        // TODO: 实现Excel导出逻辑
        return response()->json([
            'code' => 200,
            'message' => '导出功能开发中',
            'data' => null
        ]);
    }

    /**
     * 获取操作类型列表
     */
    public function types()
    {
        $types = [
            ['value' => 'login', 'label' => '登录'],
            ['value' => 'login_failed', 'label' => '登录失败'],
            ['value' => 'logout', 'label' => '退出登录'],
            ['value' => 'user_freeze', 'label' => '冻结用户'],
            ['value' => 'user_unfreeze', 'label' => '解封用户'],
            ['value' => 'kyc_approve', 'label' => 'KYC审核通过'],
            ['value' => 'kyc_reject', 'label' => 'KYC审核拒绝'],
            ['value' => 'config_update', 'label' => '更新配置'],
            ['value' => 'config_rollback', 'label' => '回滚配置'],
            ['value' => 'arbitration_resolve', 'label' => '执行仲裁'],
        ];

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => $types
        ]);
    }
}
