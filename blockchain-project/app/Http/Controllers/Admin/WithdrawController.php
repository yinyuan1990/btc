<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WithdrawController extends Controller
{
    /**
     * 提现列表
     */
    public function index(Request $request)
    {
        // TODO: 实现提现列表逻辑
        
        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'current_page' => 1,
                'data' => [],
                'total' => 0,
            ]
        ]);
    }

    /**
     * 提现详情
     */
    public function show($id)
    {
        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => null
        ]);
    }

    /**
     * 审核提现
     */
    public function review(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|integer',
            'reject_reason' => 'nullable|string|max:500',
            'txid' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        // TODO: 实现提现审核逻辑
        
        return response()->json([
            'code' => 200,
            'message' => '审核成功',
            'data' => null
        ]);
    }

    /**
     * 提现统计
     */
    public function stats()
    {
        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'pending_count' => 0,
                'pending_amount' => 0,
                'approved_count' => 0,
                'approved_amount' => 0,
            ]
        ]);
    }
}
