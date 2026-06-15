<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ProfitShareService;
use App\Models\Escrow\ProfitShare;
use Illuminate\Http\Request;

class ProfitController extends Controller
{
    protected ProfitShareService $profitShareService;

    public function __construct(ProfitShareService $profitShareService)
    {
        $this->profitShareService = $profitShareService;
    }

    /**
     * 获取分润列表
     */
    public function list(Request $request)
    {
        try {
            $query = ProfitShare::with('order:id,order_no')
                ->orderBy('created_at', 'desc');

            // 筛选状态
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            // 筛选地址
            if ($request->filled('address')) {
                $query->where('address', 'like', '%' . $request->address . '%');
            }

            // 筛选日期范围
            if ($request->filled('start_date')) {
                $query->where('created_at', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->where('created_at', '<=', $request->end_date . ' 23:59:59');
            }

            // 分页
            $perPage = $request->get('per_page', 20);
            $shares = $query->paginate($perPage);

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'list' => $shares->items(),
                    'total' => $shares->total(),
                    'current_page' => $shares->currentPage(),
                    'per_page' => $shares->perPage(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取分润列表失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 执行分润
     */
    public function execute(Request $request, $id)
    {
        try {
            $this->profitShareService->executeShare($id);

            return response()->json([
                'code' => 0,
                'message' => '分润执行成功',
                'data' => null
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '分润执行失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 批量执行分润
     */
    public function batchExecute(Request $request)
    {
        $request->validate([
            'limit' => 'nullable|integer|min:1|max:1000',
        ]);

        try {
            $limit = $request->get('limit', 100);
            $count = $this->profitShareService->executePendingShares($limit);

            return response()->json([
                'code' => 0,
                'message' => "成功执行 {$count} 条分润",
                'data' => ['count' => $count]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '批量执行失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 获取分润统计
     */
    public function statistics(Request $request)
    {
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date',
        ]);

        try {
            $stats = $this->profitShareService->getStatistics(
                $request->start_date,
                $request->end_date
            );

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => $stats
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取统计失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }
}
