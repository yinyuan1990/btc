<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Escrow\ProfitShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 运营后台 - 分润管理控制器
 */
class ProfitShareController extends Controller
{
    protected ProfitShareService $profitService;

    public function __construct(ProfitShareService $profitService)
    {
        $this->middleware('auth:admin');
        $this->profitService = $profitService;
    }

    /**
     * 获取分润配置
     * GET /api/admin/profit-share/config
     */
    public function getConfig(): JsonResponse
    {
        $config = $this->profitService->getProfitShareConfig();

        return response()->json([
            'code' => 0,
            'data' => $config,
        ]);
    }

    /**
     * 设置分润配置
     * POST /api/admin/profit-share/config
     */
    public function setConfig(Request $request): JsonResponse
    {
        $request->validate([
            'addresses' => 'required|array|min:1|max:10',
            'addresses.*' => 'required|string|regex:/^0x[a-fA-F0-9]{40}$/',
            'rates' => 'required|array|min:1|max:10',
            'rates.*' => 'required|integer|min:1',
        ]);

        try {
            // 验证数组长度一致
            if (count($request->addresses) !== count($request->rates)) {
                return response()->json([
                    'code' => 1,
                    'message' => '地址数量和比例数量不匹配',
                ], 400);
            }

            // 验证比例总和
            $totalRate = array_sum($request->rates);
            if ($totalRate != 1000) {
                return response()->json([
                    'code' => 1,
                    'message' => '分润比例总和必须为1000（千分制）',
                ], 400);
            }

            $this->profitService->setProfitShareConfig(
                $request->addresses,
                $request->rates
            );

            return response()->json([
                'code' => 0,
                'message' => '分润配置已保存',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 1,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * 分润统计
     * GET /api/admin/profit-share/stats
     */
    public function stats(Request $request): JsonResponse
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        $stats = $this->profitService->getProfitStats($startDate, $endDate);

        return response()->json([
            'code' => 0,
            'data' => $stats,
        ]);
    }

    /**
     * 分润记录列表
     * GET /api/admin/profit-share/logs
     */
    public function logs(Request $request): JsonResponse
    {
        $query = \App\Models\Escrow\ProfitShareLog::with('order')
            ->orderByDesc('created_at');

        if ($request->has('address')) {
            $query->where('address', $request->address);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $logs = $query->paginate(20);

        return response()->json([
            'code' => 0,
            'data' => $logs,
        ]);
    }
}
