<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemConfig;
use App\Models\ConfigHistory;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ConfigController extends Controller
{
    /**
     * 获取配置
     */
    public function get($key)
    {
        try {
            $config = SystemConfig::where('key', $key)->first();

            if (!$config) {
                return response()->json([
                    'code' => 0,
                    'message' => 'success',
                    'data' => $this->getDefaultConfig($key)
                ]);
            }

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'key' => $config->key,
                    'value' => $config->value,
                    'updated_at' => $config->updated_at,
                ]
            ]);
        } catch (\Exception $e) {
            \Log::error("Config get error: {$key}", ['error' => $e->getMessage()]);
            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => $this->getDefaultConfig($key)
            ]);
        }
    }

    /**
     * 获取默认配置
     */
    private function getDefaultConfig($key)
    {
        // 为了与 ConfigService 中的默认值保持一致，这里尽量复用同一套字段定义，
        // 防止前后台在保证金、手续费等配置上的结构不一致。
        $defaults = [
            'deposit' => [
                'key' => 'deposit',
                'value' => [
                    // 与 App\Services\ConfigService::getDepositConfig 中默认值保持一致
                    'min_deposit' => 500,     // 最低保证金金额（USDT）
                    'freeze_ratio' => 10,     // 每笔订单冻结比例（%）
                    'min_freeze' => 100,      // 最低冻结金额（USDT）
                    'refund_days' => 2,       // 退还申请审核时间（天）
                    'refund_fee' => 10,       // 退还手续费（%）
                    'auto_offline' => false,  // 保证金不足自动下架广告
                    'forbid_order' => false,  // 保证金不足禁止接单
                ],
                'updated_at' => now(),
            ],
            'rate' => [
                'key' => 'rate',
                'value' => [
                    'api_url' => '',
                    'api_key' => '',
                    'update_interval' => 60,
                    'manual_rate' => 7.2,
                ],
                'updated_at' => now(),
            ],
            'order' => [
                'key' => 'order',
                'value' => [
                    'min_amount' => 100,
                    'max_amount' => 50000,
                    'timeout' => 15,
                    'auto_cancel_timeout' => 30,
                ],
                'updated_at' => now(),
            ],
            'fee' => [
                'key' => 'fee',
                'value' => [
                    'buy_fee_rate' => 0.001,
                    'sell_fee_rate' => 0.001,
                    'withdraw_fee_rate' => 0.002,
                    'min_withdraw_fee' => 1,
                ],
                'updated_at' => now(),
            ],
            'profit' => [
                'key' => 'profit',
                'value' => [
                    'addresses' => [],
                    'rates' => [],
                ],
                'updated_at' => now(),
            ],
            'profit_share' => [
                'key' => 'profit_share',
                'value' => [
                    'buy_merchant_rate' => 50,
                    'buy_general_agent_rate' => 4.5,
                    'buy_agent_rate' => 3,
                    'buy_platform_rate' => 42.5,
                    'sell_merchant_rate' => 30,
                    'sell_platform_rate' => 70,
                ],
                'updated_at' => now(),
            ],
            'customer_service' => [
                'key' => 'customer_service',
                'value' => [
                    'chat_retention_days' => 90,
                ],
                'updated_at' => now(),
            ],
        ];

        return $defaults[$key] ?? [
            'key' => $key,
            'value' => [],
            'updated_at' => now(),
        ];
    }

    /**
     * 获取客服配置
     */
    public function getCustomerServiceConfig()
    {
        return $this->get('customer_service');
    }

    /**
     * 更新客服配置
     */
    public function updateCustomerServiceConfig(Request $request)
    {
        return $this->update($request, 'customer_service');
    }

    /**
     * 获取保证金配置
     */
    public function getDepositConfig()
    {
        return $this->get('deposit');
    }

    /**
     * 更新保证金配置
     */
    public function updateDepositConfig(Request $request)
    {
        return $this->update($request, 'deposit');
    }

    /**
     * 获取汇率配置
     */
    public function getRateConfig()
    {
        return $this->get('rate');
    }

    /**
     * 更新汇率配置
     */
    public function updateRateConfig(Request $request)
    {
        return $this->update($request, 'rate');
    }

    /**
     * 测试汇率API连接
     */
    public function testRateConnection(Request $request)
    {
        return $this->testRateApi($request);
    }

    /**
     * 获取订单配置
     */
    public function getOrderConfig()
    {
        return $this->get('order');
    }

    /**
     * 更新订单配置
     */
    public function updateOrderConfig(Request $request)
    {
        return $this->update($request, 'order');
    }

    /**
     * 获取手续费配置
     */
    public function getFeeConfig()
    {
        return $this->get('fee');
    }

    /**
     * 更新手续费配置
     */
    public function updateFeeConfig(Request $request)
    {
        return $this->update($request, 'fee');
    }

    /**
     * 获取分润配置
     */
    public function getProfitConfig()
    {
        return $this->get('profit');
    }

    /**
     * 获取利润分配配置
     */
    public function getProfitShareConfig()
    {
        return $this->get('profit_share');
    }

    /**
     * 更新利润分配配置
     */
    public function updateProfitShareConfig(Request $request)
    {
        return $this->update($request, 'profit_share');
    }

    /**
     * 更新分润配置
     */
    public function updateProfitConfig(Request $request)
    {
        return $this->update($request, 'profit');
    }

    /**
     * 获取配置历史
     */
    public function getConfigHistory(Request $request)
    {
        try {
            $query = ConfigHistory::with('admin:id,username')
                ->orderBy('created_at', 'desc');

            // 筛选配置key
            if ($request->filled('key')) {
                $query->where('key', $request->key);
            }

            // 分页
            $perPage = $request->get('per_page', 20);
            $history = $query->paginate($perPage);

            return response()->json([
                'code' => 200,
                'message' => 'success',
                'data' => $history
            ]);
        } catch (\Exception $e) {
            // 如果表不存在，返回空列表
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

    /**
     * 回滚配置
     */
    public function rollbackConfig(Request $request, $id)
    {
        return $this->rollback($request, $id);
    }

    /**
     * 更新配置
     */
    public function update(Request $request, $key)
    {
        $validator = Validator::make($request->all(), [
            'value' => 'required',
            'reason' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        try {
            $config = SystemConfig::where('key', $key)->first();
            $newValue = $request->value;

            if (!$config) {
                $config = SystemConfig::create([
                    'key' => $key,
                    'value' => $newValue,
                ]);
                $oldValue = null;
            } else {
                $oldValue = $config->value;
                $config->value = $newValue;
                $config->save();
            }

            // 清除配置缓存
            app(\App\Services\ConfigService::class)->clearCache($key);

            // 保存配置历史
            try {
                ConfigHistory::create([
                    'key' => $key,
                    'old_value' => is_array($oldValue) ? json_encode($oldValue) : $oldValue,
                    'new_value' => is_array($newValue) ? json_encode($newValue) : $newValue,
                    'admin_id' => auth('admin')->id(),
                    'reason' => $request->reason ?? '更新配置',
                    'created_at' => now(),
                ]);
            } catch (\Exception $e) {
                // 忽略历史记录错误
            }

            try {
                $this->logAdminAction(
                    auth('admin')->id(),
                    'config_update',
                    "更新配置: {$key}",
                    $request,
                    ['key' => $key, 'value' => is_array($oldValue) ? json_encode($oldValue) : $oldValue],
                    ['key' => $key, 'value' => is_array($newValue) ? json_encode($newValue) : $newValue]
                );
            } catch (\Exception $e) {
                // 忽略日志错误
            }

            return response()->json([
                'code' => 0,
                'message' => '更新成功',
                'data' => null
            ]);
        } catch (\Exception $e) {
            \Log::error("Config update error: {$key}", ['error' => $e->getMessage()]);
            return response()->json([
                'code' => 500,
                'message' => '保存失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 获取配置历史
     */
    public function history(Request $request, $key)
    {
        $query = ConfigHistory::where('key', $key)
            ->with('admin:id,username')
            ->orderBy('created_at', 'desc');

        // 分页
        $perPage = $request->get('per_page', 20);
        $history = $query->paginate($perPage);

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => $history
        ]);
    }

    /**
     * 回滚配置
     */
    public function rollback(Request $request, $historyId)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        $history = ConfigHistory::find($historyId);

        if (!$history) {
            return response()->json([
                'code' => 404,
                'message' => '历史记录不存在',
                'data' => null
            ], 404);
        }

        $config = SystemConfig::where('key', $history->key)->first();

        if (!$config) {
            return response()->json([
                'code' => 404,
                'message' => '配置不存在',
                'data' => null
            ], 404);
        }

        $oldValue = $config->value;
        $config->value = $history->old_value;
        $config->save();

        // 保存配置历史
        ConfigHistory::create([
            'key' => $history->key,
            'old_value' => $oldValue,
            'new_value' => $history->old_value,
            'admin_id' => auth('admin')->id(),
            'reason' => '回滚配置: ' . $request->reason,
            'created_at' => now(),
        ]);

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'config_rollback',
            "回滚配置: {$history->key}",
            $request,
            ['key' => $history->key, 'value' => $oldValue],
            ['key' => $history->key, 'value' => $history->old_value]
        );

        return response()->json([
            'code' => 200,
            'message' => '回滚成功',
            'data' => null
        ]);
    }

    /**
     * 测试汇率API连接
     */
    public function testRateApi(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'api_url' => 'required|url',
            'api_key' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 400,
                'message' => '参数错误',
                'data' => $validator->errors()
            ], 400);
        }

        try {
            // TODO: 实现汇率API测试逻辑
            $client = new \GuzzleHttp\Client();
            $response = $client->get($request->api_url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $request->api_key,
                ],
                'timeout' => 10,
            ]);

            $data = json_decode($response->getBody(), true);

            return response()->json([
                'code' => 200,
                'message' => '连接成功',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '连接失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 发送测试邮件
     */
    public function sendTestEmail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'to' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 1, 'message' => '请输入有效的邮箱地址']);
        }

        try {
            $to = $request->input('to');
            $fromAddress = config('mail.from.address');
            $fromName = config('mail.from.name');

            \Mail::raw("这是一封来自 OTC 系统的测试邮件。\n\n发送时间: " . now()->toDateTimeString() . "\n发件人: {$fromAddress}\n\n如果您收到此邮件，说明邮箱配置正确。", function ($message) use ($to, $fromName) {
                $message->to($to)
                    ->subject("[{$fromName}] 邮箱配置测试");
            });

            return response()->json([
                'code' => 0,
                'message' => '测试邮件已发送',
                'data' => [
                    'to' => $to,
                    'from' => $fromAddress,
                    'driver' => config('mail.driver'),
                    'host' => config('mail.host'),
                    'port' => config('mail.port'),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '发送失败: ' . $e->getMessage(),
                'data' => [
                    'from' => config('mail.from.address'),
                    'driver' => config('mail.driver'),
                    'host' => config('mail.host'),
                    'port' => config('mail.port'),
                ]
            ], 500);
        }
    }

    /**
     * 获取短信模板配置
     */
    public function getSmsConfig()
    {
        $templates = [
            '您的验证码是{$code}，有效期5分钟',
            '您的验证码是{$code}。如非本人操作，请忽略本短信',
            '您的注册验证码为{$code}，请勿泄露给他人，若非本人操作，请忽略此信息。',
            '您正在登录，您的验证码是{$code}。如非本人操作，请忽略本短信',
            '正在找回密码，您的验证码是{$code}',
        ];

        $config = SystemConfig::where('key', 'sms_template')->first();
        $selectedIndex = 0;
        if ($config) {
            $val = json_decode($config->value, true);
            $selectedIndex = $val['index'] ?? 0;
        }

        return response()->json([
            'code' => 0,
            'data' => [
                'templates' => $templates,
                'selected_index' => $selectedIndex,
                'test_mode' => config('app.sms_test_mode'),
                'gateway' => config('easysms.default.gateways.0', 'huanxun'),
                'sp_code' => config('easysms.gateways.huanxun.sp_code'),
                'login_name' => config('easysms.gateways.huanxun.login_name'),
            ]
        ]);
    }

    /**
     * 更新短信模板配置
     */
    public function updateSmsConfig(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'index' => 'required|integer|min:0|max:4',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 1, 'message' => '请选择有效的模板']);
        }

        SystemConfig::updateOrCreate(
            ['key' => 'sms_template'],
            ['value' => json_encode(['index' => $request->input('index')])]
        );

        return response()->json(['code' => 0, 'message' => '模板已更新']);
    }

    /**
     * 发送测试短信
     */
    public function sendTestSms(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|min:5',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 1, 'message' => '请输入有效的手机号']);
        }

        try {
            $phone = $request->input('phone');
            $code = rand(100000, 999999);
            $template = \SMSTemplates();
            $content = sprintf($template, $code);

            $easySms = app('easysms');
            $result = $easySms->send($phone, ['content' => $content]);

            return response()->json([
                'code' => 0,
                'message' => '测试短信已发送',
                'data' => [
                    'phone' => $phone,
                    'content' => $content,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '发送失败: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function getOrderNotifyTemplates()
    {
        $defaults = [
            'order_matched' => [
                'subject' => '新订单匹配通知',
                'body' => "您有新订单匹配成功，订单号：{order_no}，金额：{usdt_amount} USDT，请登录系统查看。",
            ],
            'buyer_paid' => [
                'subject' => '买家付款通知',
                'body' => "订单买家已确认付款，请及时核实。",
            ],
        ];

        $config = SystemConfig::where('key', 'order_notify_templates')->first();
        $templates = $config ? json_decode($config->value, true) : $defaults;

        return response()->json([
            'code' => 0,
            'data' => [
                'templates' => $templates,
                'variables' => ['{order_no}', '{usdt_amount}', '{cny_amount}'],
            ]
        ]);
    }

    public function updateOrderNotifyTemplates(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'templates' => 'required|array',
            'templates.order_matched.subject' => 'required|string',
            'templates.order_matched.body' => 'required|string',
            'templates.buyer_paid.subject' => 'required|string',
            'templates.buyer_paid.body' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['code' => 1, 'message' => '请填写完整的模板内容']);
        }

        SystemConfig::updateOrCreate(
            ['key' => 'order_notify_templates'],
            ['value' => json_encode($request->input('templates'), JSON_UNESCAPED_UNICODE)]
        );

        return response()->json(['code' => 0, 'message' => '通知模板已更新']);
    }

    public function toggleSmsTestMode(Request $request)
    {
        $enabled = $request->boolean('enabled');

        $envPath = base_path('.env');
        $envContent = file_get_contents($envPath);
        $envContent = preg_replace('/^SMS_TEST_MODE=.*/m', 'SMS_TEST_MODE=' . ($enabled ? 'true' : 'false'), $envContent);
        file_put_contents($envPath, $envContent);

        \Artisan::call('config:cache');

        return response()->json(['code' => 0, 'message' => '短信测试模式已' . ($enabled ? '开启' : '关闭')]);
    }

    /**
     * 获取当前邮箱配置（脱敏）
     */
    public function getEmailConfig()
    {
        $username = config('mail.username', '');
        return response()->json([
            'code' => 0,
            'data' => [
                'driver' => config('mail.driver'),
                'host' => config('mail.host'),
                'port' => config('mail.port'),
                'username' => $username,
                'from_address' => config('mail.from.address'),
                'from_name' => config('mail.from.name'),
                'encryption' => config('mail.encryption'),
            ]
        ]);
    }

    /**
     * 获取新手指南配置
     */
    public function getGuideFile()
    {
        return $this->get('guide_file');
    }

    /**
     * 更新新手指南配置
     */
    public function updateGuideFile(Request $request)
    {
        return $this->update($request, 'guide_file');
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
            'old_data' => $oldData ? json_encode($oldData) : null,
            'new_data' => $newData ? json_encode($newData) : null,
            'created_at' => now(),
        ]);
    }
}
