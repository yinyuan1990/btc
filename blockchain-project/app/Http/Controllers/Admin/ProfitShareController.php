<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProfitShareController extends Controller
{
    /**
     * 获取分润配置
     */
    public function getConfig()
    {
        // TODO: 从数据库或配置文件读取
        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'addresses' => [],
                'rates' => [],
            ]
        ]);
    }

    /**
     * 设置分润配置
     */
    public function setConfig(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'addresses' => 'required|array',
            'rates' => 'required|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        // TODO: 保存到数据库或配置文件
        
        return response()->json([
            'code' => 200,
            'message' => '配置成功',
            'data' => null
        ]);
    }

    /**
     * 分润统计
     */
    public function stats()
    {
        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'total_profit' => 0,
                'distributed_profit' => 0,
                'pending_profit' => 0,
            ]
        ]);
    }

    /**
     * 分润记录
     */
    public function logs(Request $request)
    {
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
}
