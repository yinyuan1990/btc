<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RateConfig;
use App\Models\MerchantRateConfig;
use App\Services\Escrow\RateConfigService;
use App\Services\Escrow\AutoRateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RateConfigController extends Controller
{
    protected RateConfigService $rateService;
    protected AutoRateService $autoRateService;

    public function __construct(RateConfigService $rateService, AutoRateService $autoRateService)
    {
        $this->rateService = $rateService;
        $this->autoRateService = $autoRateService;
    }

    /**
     * 获取当前汇率配置
     */
    public function getCurrent()
    {
        $rate = $this->rateService->getCurrentRate();
        $autoSetting = $this->autoRateService->getSetting();

        $rate['auto_rate'] = $autoSetting;

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $rate,
        ]);
    }

    /**
     * 获取/设置自动汇率开关
     */
    public function autoRateSetting(Request $request)
    {
        if ($request->isMethod('post')) {
            $validator = Validator::make($request->all(), [
                'enabled' => 'required|boolean',
                'platform' => 'nullable|in:okx,binance',
            ]);

            if ($validator->fails()) {
                return response()->json(['code' => 422, 'message' => $validator->errors()->first()], 422);
            }

            try {
                $setting = $this->autoRateService->saveSetting(
                    $request->boolean('enabled'),
                    $request->input('platform', 'okx')
                );
            } catch (\Exception $e) {
                return response()->json(['code' => 1, 'message' => '设置已保存，但汇率拉取失败: ' . $e->getMessage(), 'data' => $this->autoRateService->getSetting()]);
            }

            return response()->json(['code' => 0, 'message' => '设置已保存', 'data' => $setting]);
        }

        return response()->json(['code' => 0, 'data' => $this->autoRateService->getSetting()]);
    }

    /**
     * 手动触发拉取最新汇率
     */
    public function fetchAutoRate(Request $request)
    {
        $platform = $request->input('platform', 'okx');

        try {
            $rate = $this->autoRateService->fetchAndUpdate($platform);
        } catch (\Exception $e) {
            return response()->json(['code' => 1, 'message' => '拉取异常: ' . $e->getMessage(), 'data' => null]);
        }

        if (!$rate) {
            return response()->json(['code' => 1, 'message' => '拉取失败，服务器无法连接交易所，请稍后重试', 'data' => null]);
        }

        return response()->json([
            'code' => 0,
            'message' => '拉取成功',
            'data' => [
                'rate' => $rate,
                'platform' => $platform,
                'fetched_at' => now()->toDateTimeString(),
            ],
        ]);
    }

    /**
     * 获取汇率配置历史
     */
    public function getHistory(Request $request)
    {
        $query = RateConfig::with('creator:id,username')
            ->orderBy('created_at', 'desc');

        $perPage = $request->get('per_page', 20);
        $configs = $query->paginate($perPage);

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $configs->items(),
                'total' => $configs->total(),
                'current_page' => $configs->currentPage(),
                'per_page' => $configs->perPage(),
                'last_page' => $configs->lastPage(),
            ],
        ]);
    }

    /**
     * 保存汇率配置
     */
    public function save(Request $request)
    {
        $autoSetting = $this->autoRateService->getSetting();
        $baseRateRule = ($autoSetting['enabled'] ?? false) ? 'nullable' : 'required';

        $validator = Validator::make($request->all(), [
            'base_rate' => "{$baseRateRule}|numeric|min:0|max:100",
            'buy_float_rate' => 'required|numeric|min:0|max:1',
            'sell_float_rate' => 'required|numeric|min:0|max:1',
            'c2c_buy_float_rate' => 'nullable|numeric|min:0|max:1',
            'c2c_sell_float_rate' => 'nullable|numeric|min:0|max:1',
            'effective_at' => 'nullable|date',
        ], [
            'base_rate.required' => '基础汇率不能为空（自动拉取关闭时必填）',
            'base_rate.numeric' => '基础汇率必须是数字',
            'buy_float_rate.required' => '买入上浮比例不能为空',
            'sell_float_rate.required' => '卖出下浮比例不能为空',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 422,
                'message' => $validator->errors()->first(),
                'data' => null,
            ], 422);
        }

        $data = $request->only(['base_rate', 'buy_float_rate', 'sell_float_rate', 'c2c_buy_float_rate', 'c2c_sell_float_rate', 'effective_at']);

        if (empty($data['base_rate']) && ($autoSetting['enabled'] ?? false)) {
            $autoRate = $this->autoRateService->getCachedRate();
            if ($autoRate) {
                $data['base_rate'] = $autoRate;
            } else {
                return response()->json(['code' => 422, 'message' => '自动汇率尚未获取，请手动填写或等待拉取'], 422);
            }
        }

        $config = $this->rateService->saveRateConfig($data, auth('admin')->id());

        return response()->json([
            'code' => 0,
            'message' => '保存成功',
            'data' => $config,
        ]);
    }

    /**
     * 获取承兑商专属汇率列表
     */
    public function getMerchantRates(Request $request)
    {
        $query = MerchantRateConfig::with('merchant:id,user_id')
            ->where('status', MerchantRateConfig::STATUS_ENABLED);

        if ($request->filled('merchant_id')) {
            $query->where('merchant_id', $request->merchant_id);
        }

        if ($request->filled('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        $perPage = $request->get('per_page', 20);
        $configs = $query->paginate($perPage);

        // 添加承兑商用户信息
        $list = $configs->items();
        foreach ($list as &$config) {
            if ($config->merchant && $config->merchant->user_id) {
                $user = \App\Models\User::find($config->merchant->user_id);
                $config->merchant_name = $user->username ?? '';
                $config->merchant_phone = $user->phone ?? '';
            }
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $configs->total(),
                'current_page' => $configs->currentPage(),
                'per_page' => $configs->perPage(),
                'last_page' => $configs->lastPage(),
            ],
        ]);
    }

    /**
     * 保存承兑商专属汇率
     */
    public function saveMerchantRate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'merchant_id' => 'required|exists:otc_merchants,id',
            'payment_method' => 'nullable|in:alipay,bank,wechat',
            'buy_rate' => 'nullable|numeric|min:0|max:100',
            'sell_rate' => 'nullable|numeric|min:0|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 422,
                'message' => $validator->errors()->first(),
                'data' => null,
            ], 422);
        }

        $config = $this->rateService->saveMerchantRate($request->all());

        return response()->json([
            'code' => 0,
            'message' => '保存成功',
            'data' => $config,
        ]);
    }

    /**
     * 删除承兑商专属汇率
     */
    public function deleteMerchantRate($id)
    {
        $config = MerchantRateConfig::find($id);

        if (!$config) {
            return response()->json([
                'code' => 404,
                'message' => '配置不存在',
                'data' => null,
            ], 404);
        }

        $config->delete();

        return response()->json([
            'code' => 0,
            'message' => '删除成功',
            'data' => null,
        ]);
    }

    /**
     * 强制刷新汇率缓存
     */
    public function refreshCache()
    {
        $rate = $this->rateService->refreshCache();

        return response()->json([
            'code' => 0,
            'message' => '刷新成功',
            'data' => $rate,
        ]);
    }
}
