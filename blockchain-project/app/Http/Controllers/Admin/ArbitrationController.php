<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ArbitrationController extends Controller
{
    /**
     * 仲裁列表
     */
    public function index(Request $request)
    {
        // 权限检查：只有客服和管理员可以查看仲裁列表
        if (!auth('admin')->user()->hasRole(['admin', 'customer_service'])) {
            return response()->json([
                'code' => 403,
                'message' => '无权访问',
            ], 403);
        }
        
        try {
            $query = \App\Models\Escrow\EscrowOrder::with([
                'member:id,username,phone',
                'merchant:id,user_id'
            ])
            ->where('status', \App\Models\Escrow\EscrowOrder::STATUS_ARBITRATING)
            ->orderBy('created_at', 'desc');

            // 筛选订单类型
            if ($request->filled('type')) {
                $query->where('order_type', $request->type);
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
            $orders = $query->paginate($perPage);

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'list' => $orders->items(),
                    'total' => $orders->total(),
                    'current_page' => $orders->currentPage(),
                    'per_page' => $orders->perPage(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取仲裁列表失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 仲裁详情
     */
    public function show($id)
    {
        try {
            $order = \App\Models\Escrow\EscrowOrder::with([
                'member:id,username,phone,email',
                'merchant:id,user_id',
                'proofs',
                'chatMessages' => function ($query) {
                    $query->orderBy('created_at', 'asc');
                }
            ])->findOrFail($id);

            if ($order->status !== \App\Models\Escrow\EscrowOrder::STATUS_ARBITRATING) {
                return response()->json([
                    'code' => 400,
                    'message' => '该订单不在仲裁状态',
                    'data' => null
                ], 400);
            }

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => $order
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取仲裁详情失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 导出订单图片证据
     */
    public function exportImages($id)
    {
        try {
            $order = \App\Models\Escrow\EscrowOrder::findOrFail($id);
            
            // 获取订单的所有图片消息
            $imageMessages = \App\Models\Escrow\OrderChat::where('order_id', $id)
                ->where('msg_type', \App\Models\Escrow\OrderChat::MSG_IMAGE)
                ->whereNotNull('file_url')
                ->get();
            
            if ($imageMessages->isEmpty()) {
                return response()->json([
                    'code' => 404,
                    'message' => '该订单没有图片证据',
                ], 404);
            }
            
            // 创建ZIP文件
            $zipFileName = 'order_' . $order->order_no . '_images_' . date('YmdHis') . '.zip';
            $zipPath = storage_path('app/temp/' . $zipFileName);
            
            // 确保目录存在
            if (!file_exists(dirname($zipPath))) {
                mkdir(dirname($zipPath), 0755, true);
            }
            
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::CREATE) !== TRUE) {
                throw new \Exception('无法创建ZIP文件');
            }
            
            foreach ($imageMessages as $index => $message) {
                $imageUrl = $message->file_url;
                // 如果是相对路径，转换为绝对路径
                if (!filter_var($imageUrl, FILTER_VALIDATE_URL)) {
                    $imagePath = public_path($imageUrl);
                } else {
                    // 如果是URL，需要下载
                    $imagePath = storage_path('app/temp/temp_image_' . $index . '.jpg');
                    file_put_contents($imagePath, file_get_contents($imageUrl));
                }
                
                if (file_exists($imagePath)) {
                    $zip->addFile($imagePath, 'image_' . ($index + 1) . '_' . basename($imagePath));
                }
            }
            
            $zip->close();
            
            // 返回文件下载
            return response()->download($zipPath, $zipFileName)->deleteFileAfterSend(true);
            
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '导出图片失败: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 执行仲裁
     */
    public function execute(Request $request, $id)
    {
        // 权限检查：只有客服和管理员可以执行仲裁
        if (!auth('admin')->user()->hasRole(['admin', 'customer_service'])) {
            return response()->json([
                'code' => 403,
                'message' => '无权执行仲裁操作',
            ], 403);
        }
        
        $validator = Validator::make($request->all(), [
            'result' => 'required|string|max:1000',
            'release_to_merchant' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        try {
            $order = \App\Models\Escrow\EscrowOrder::findOrFail($id);

            if ($order->status !== \App\Models\Escrow\EscrowOrder::STATUS_ARBITRATING) {
                return response()->json([
                    'code' => 400,
                    'message' => '该订单不在仲裁状态',
                    'data' => null
                ], 400);
            }

            // 调用订单服务执行仲裁
            $orderService = app(\App\Services\Escrow\EscrowOrderService::class);
            $orderService->executeArbitration($id, $request->release_to_merchant);

            // 记录操作日志
            $this->logAdminAction(
                auth('admin')->id(),
                'arbitration_execute',
                "执行仲裁: 订单#{$order->order_no}",
                $request,
                ['order_id' => $id, 'status' => \App\Models\Escrow\EscrowOrder::STATUS_ARBITRATING],
                [
                    'order_id' => $id,
                    'status' => \App\Models\Escrow\EscrowOrder::STATUS_COMPLETED,
                    'result' => $request->result,
                    'release_to_merchant' => $request->release_to_merchant
                ]
            );

            return response()->json([
                'code' => 0,
                'message' => '仲裁执行成功',
                'data' => null
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '仲裁执行失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 记录管理员操作日志
     */
    private function logAdminAction($adminId, $type, $content, $request, $oldData = null, $newData = null)
    {
        try {
            AdminLog::create([
                'admin_id' => $adminId,
                'type' => $type,
                'content' => $content,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'before_data' => $oldData ? json_encode($oldData) : null,
                'after_data' => $newData ? json_encode($newData) : null,
                'created_at' => now(),
            ]);
        } catch (\Exception $e) {
            \Log::error('Failed to log admin action', [
                'error' => $e->getMessage(),
                'admin_id' => $adminId,
                'type' => $type,
            ]);
        }
    }
}
