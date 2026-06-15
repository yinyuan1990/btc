<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BMerchant;
use App\Models\BMerchantApiConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BMerchantApiManageController extends Controller
{
    /**
     * 获取商户API配置
     */
    public function getConfig($merchantId)
    {
        $merchant = BMerchant::find($merchantId);
        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '商户不存在',
            ], 404);
        }

        $config = BMerchantApiConfig::where('merchant_id', $merchantId)->first();

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => $config,
        ]);
    }

    /**
     * 创建或更新API配置
     */
    public function saveConfig(Request $request, $merchantId)
    {
        $validator = Validator::make($request->all(), [
            'ip_whitelist' => 'nullable|array',
            'notify_url' => 'nullable|url',
            'enabled' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors(),
            ], 400);
        }

        $merchant = BMerchant::find($merchantId);
        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '商户不存在',
            ], 404);
        }

        $config = BMerchantApiConfig::where('merchant_id', $merchantId)->first();

        if ($config) {
            // 更新
            $config->update([
                'ip_whitelist' => $request->input('ip_whitelist'),
                'notify_url' => $request->input('notify_url'),
                'enabled' => $request->input('enabled', true),
            ]);
        } else {
            // 创建
            $config = BMerchantApiConfig::create([
                'merchant_id' => $merchantId,
                'api_key' => BMerchantApiConfig::generateApiKey(),
                'api_secret' => BMerchantApiConfig::generateApiSecret(),
                'ip_whitelist' => $request->input('ip_whitelist'),
                'notify_url' => $request->input('notify_url'),
                'enabled' => $request->input('enabled', true),
            ]);
        }

        return response()->json([
            'code' => 200,
            'message' => '保存成功',
            'data' => $config,
        ]);
    }

    /**
     * 重新生成API密钥
     */
    public function regenerateKeys($merchantId)
    {
        $merchant = BMerchant::find($merchantId);
        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '商户不存在',
            ], 404);
        }

        $config = BMerchantApiConfig::where('merchant_id', $merchantId)->first();
        if (!$config) {
            return response()->json([
                'code' => 404,
                'message' => 'API配置不存在',
            ], 404);
        }

        $config->update([
            'api_key' => BMerchantApiConfig::generateApiKey(),
            'api_secret' => BMerchantApiConfig::generateApiSecret(),
        ]);

        return response()->json([
            'code' => 200,
            'message' => 'API密钥已重新生成',
            'data' => $config,
        ]);
    }

    /**
     * 获取API调用日志
     */
    public function getLogs(Request $request, $merchantId)
    {
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        $query = \App\Models\BMerchantApiLog::where('merchant_id', $merchantId);

        // 时间筛选
        if ($request->has('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }
        if ($request->has('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        // 接口筛选
        if ($request->has('endpoint')) {
            $query->where('endpoint', 'like', '%' . $request->input('endpoint') . '%');
        }

        $total = $query->count();
        $logs = $query->orderBy('created_at', 'desc')
            ->skip(($page - 1) * $pageSize)
            ->take($pageSize)
            ->get();

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => [
                'list' => $logs,
                'total' => $total,
                'page' => $page,
                'page_size' => $pageSize,
            ],
        ]);
    }
}
