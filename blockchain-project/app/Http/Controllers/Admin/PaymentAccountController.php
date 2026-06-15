<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PaymentAccountController extends Controller
{
    /**
     * 收款账户列表
     */
    public function index(Request $request)
    {
        // TODO: 实现收款账户列表逻辑
        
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
     * 创建收款账户
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'account_type' => 'required|integer|in:1,2,3',
            'account_name' => 'required|string|max:100',
            'account_number' => 'required|string|max:100',
            'bank_name' => 'nullable|string|max:100',
            'qr_code_url' => 'nullable|string|max:255',
            'daily_limit' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'errors' => $validator->errors()
            ], 400);
        }

        // TODO: 保存到数据库
        // $account = PaymentAccount::create($request->all());
        
        return response()->json([
            'code' => 0,
            'message' => '创建成功',
            'data' => null
        ]);
    }

    /**
     * 更新收款账户
     */
    public function update(Request $request, $id)
    {
        // TODO: 更新数据库
        
        return response()->json([
            'code' => 200,
            'message' => '更新成功',
            'data' => null
        ]);
    }

    /**
     * 切换账户状态
     */
    public function toggleStatus($id)
    {
        // TODO: 切换状态
        
        return response()->json([
            'code' => 200,
            'message' => '操作成功',
            'data' => null
        ]);
    }

    /**
     * 删除收款账户
     */
    public function destroy($id)
    {
        // TODO: 删除账户
        
        return response()->json([
            'code' => 200,
            'message' => '删除成功',
            'data' => null
        ]);
    }
}
