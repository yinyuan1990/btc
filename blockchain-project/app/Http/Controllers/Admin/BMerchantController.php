<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BMerchant;
use App\Models\BMerchantApiConfig;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class BMerchantController extends Controller
{
    /**
     * 获取B端商户列表
     */
    public function index(Request $request)
    {
        $query = BMerchant::query();

        // 搜索
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->where(function($q) use ($keyword) {
                $q->where('merchant_name', 'like', "%{$keyword}%")
                  ->orWhere('merchant_no', 'like', "%{$keyword}%")
                  ->orWhere('email', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%");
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
        $merchants = $query->paginate($perPage);

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $merchants->items(),
                'total' => $merchants->total(),
                'current_page' => $merchants->currentPage(),
                'per_page' => $merchants->perPage(),
                'last_page' => $merchants->lastPage(),
            ]
        ]);
    }

    /**
     * 创建B端商户
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'merchant_name' => 'required|string|max:100',
            'email' => 'required|email|unique:b_merchants,email',
            'phone' => 'required|string|max:20',
            'website' => 'nullable|url|max:255',
            'whatsapp' => 'nullable|string|max:50',
            'telegram' => 'nullable|string|max:50',
            'buy_fee_rate' => 'required|numeric|min:0|max:1',
            'sell_fee_rate' => 'required|numeric|min:0|max:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        // 生成商户单号：MER + 时间戳 + 随机数
        $merchantNo = 'MER' . time() . rand(1000, 9999);

        $merchant = BMerchant::create([
            'merchant_no' => $merchantNo,
            'merchant_name' => $request->merchant_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'website' => $request->website,
            'whatsapp' => $request->whatsapp,
            'telegram' => $request->telegram,
            'buy_fee_rate' => $request->buy_fee_rate,
            'sell_fee_rate' => $request->sell_fee_rate,
            'status' => 1,
            'created_at' => now(),
        ]);

        // 自动生成API配置
        $this->generateApiConfig($merchant->id);

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'b_merchant_create',
            "创建B端商户 - {$merchant->merchant_name}",
            $request,
            null,
            $merchant->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '创建成功',
            'data' => $merchant
        ]);
    }

    /**
     * 更新B端商户
     */
    public function update(Request $request, $id)
    {
        $merchant = BMerchant::find($id);

        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '商户不存在',
                'data' => null
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'merchant_name' => 'sometimes|required|string|max:100',
            'email' => 'sometimes|required|email|unique:b_merchants,email,' . $id,
            'phone' => 'sometimes|required|string|max:20',
            'website' => 'nullable|url|max:255',
            'whatsapp' => 'nullable|string|max:50',
            'telegram' => 'nullable|string|max:50',
            'buy_fee_rate' => 'sometimes|required|numeric|min:0|max:1',
            'sell_fee_rate' => 'sometimes|required|numeric|min:0|max:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $oldData = $merchant->toArray();
        $merchant->update($request->only([
            'merchant_name', 'email', 'phone', 'website',
            'whatsapp', 'telegram', 'buy_fee_rate', 'sell_fee_rate'
        ]));

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'b_merchant_update',
            "更新B端商户 - {$merchant->merchant_name}",
            $request,
            $oldData,
            $merchant->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '更新成功',
            'data' => $merchant
        ]);
    }

    /**
     * 启用/关闭商户
     */
    public function toggleStatus(Request $request, $id)
    {
        $merchant = BMerchant::find($id);

        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '商户不存在',
                'data' => null
            ], 404);
        }

        $oldData = $merchant->toArray();
        $merchant->status = $merchant->status == 1 ? 0 : 1;
        $merchant->save();

        $action = $merchant->status == 1 ? '启用' : '关闭';

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'b_merchant_toggle_status',
            "{$action}B端商户 - {$merchant->merchant_name}",
            $request,
            $oldData,
            $merchant->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => "{$action}成功",
            'data' => null
        ]);
    }

    /**
     * 获取API配置
     */
    public function getApiConfig($id)
    {
        $config = BMerchantApiConfig::where('merchant_id', $id)->first();

        if (!$config) {
            return response()->json([
                'code' => 404,
                'message' => 'API配置不存在',
                'data' => null
            ], 404);
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $config
        ]);
    }

    /**
     * 更新API配置
     */
    public function updateApiConfig(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'ip_whitelist' => 'nullable|string',
            'rate_limit' => 'required|integer|min:0',
            'signature_method' => 'required|in:md5,sha256',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $config = BMerchantApiConfig::where('merchant_id', $id)->first();

        if (!$config) {
            return response()->json([
                'code' => 404,
                'message' => 'API配置不存在',
                'data' => null
            ], 404);
        }

        $oldData = $config->toArray();
        $config->update([
            'ip_whitelist' => $request->ip_whitelist,
            'rate_limit' => $request->rate_limit,
            'signature_method' => $request->signature_method,
        ]);

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'b_merchant_api_config_update',
            "更新B端商户API配置 - 商户ID: {$id}",
            $request,
            $oldData,
            $config->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '更新成功',
            'data' => $config
        ]);
    }

    /**
     * 重置API密钥
     */
    public function resetApiKey(Request $request, $id)
    {
        $config = BMerchantApiConfig::where('merchant_id', $id)->first();

        if (!$config) {
            return response()->json([
                'code' => 404,
                'message' => 'API配置不存在',
                'data' => null
            ], 404);
        }

        $merchant = BMerchant::find($id);

        $oldApiKey = $config->api_key;
        $newApiKey = Str::random(32);
        $newApiSecret = Str::random(64);

        $config->api_key = $newApiKey;
        $config->api_secret = $newApiSecret;
        $config->save();

        // TODO: 发送短信通知商户
        // $this->sendSMS($merchant->phone, "您的API密钥已重置，请及时更新配置。");

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'b_merchant_api_key_reset',
            "重置B端商户API密钥 - 商户ID: {$id}",
            $request,
            ['old_api_key' => $oldApiKey],
            ['new_api_key' => $newApiKey]
        );

        return response()->json([
            'code' => 0,
            'message' => '密钥重置成功',
            'data' => [
                'api_key' => $newApiKey,
                'api_secret' => $newApiSecret,
            ]
        ]);
    }

    /**
     * 生成API配置
     */
    private function generateApiConfig($merchantId)
    {
        BMerchantApiConfig::create([
            'merchant_id' => $merchantId,
            'api_key' => Str::random(32),
            'api_secret' => Str::random(64),
            'ip_whitelist' => '',
            'rate_limit' => 1000,
            'signature_method' => 'sha256',
            'created_at' => now(),
        ]);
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
