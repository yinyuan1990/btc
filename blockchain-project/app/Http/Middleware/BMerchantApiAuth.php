<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\BMerchantApiConfig;
use Illuminate\Support\Facades\Log;

class BMerchantApiAuth
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $startTime = microtime(true);
        
        // 获取参数
        $merchantCode = $request->input('merchant_code');
        $timestamp = $request->input('timestamp');
        $sign = $request->input('sign');
        $ip = $request->ip();

        // 验证必填参数
        if (!$merchantCode || !$timestamp || !$sign) {
            return $this->error('缺少必填参数：merchant_code, timestamp, sign');
        }

        // 查找商户
        $merchant = \App\Models\BMerchant::where('merchant_code', $merchantCode)->first();
        if (!$merchant) {
            return $this->error('商户不存在');
        }

        // 查找API配置
        $apiConfig = BMerchantApiConfig::where('merchant_id', $merchant->id)->first();
        if (!$apiConfig) {
            return $this->error('API配置不存在');
        }

        // 验证是否启用
        if (!$apiConfig->enabled) {
            return $this->error('API已禁用');
        }

        // 验证IP白名单
        if (!$apiConfig->verifyIp($ip)) {
            Log::warning('B端API IP验证失败', [
                'merchant_code' => $merchantCode,
                'ip' => $ip,
                'whitelist' => $apiConfig->ip_whitelist,
            ]);
            return $this->error('IP地址未授权');
        }

        // 验证时间戳
        if (!$apiConfig->verifyTimestamp($timestamp)) {
            return $this->error('时间戳无效或已过期');
        }

        // 验证签名
        $params = $request->all();
        if (!$apiConfig->verifySign($params, $sign)) {
            Log::warning('B端API签名验证失败', [
                'merchant_code' => $merchantCode,
                'params' => $params,
            ]);
            return $this->error('签名验证失败');
        }

        // 更新最后使用时间
        $apiConfig->updateLastUsed();

        // 将商户和API配置附加到请求
        $request->merge([
            'b_merchant' => $merchant,
            'b_api_config' => $apiConfig,
        ]);

        // 执行请求
        $response = $next($request);
        
        // 记录API调用日志
        $duration = (microtime(true) - $startTime) * 1000; // 毫秒
        \App\Models\BMerchantApiLog::logApiCall(
            $merchant->id,
            $apiConfig->api_key,
            $request->path(),
            $request->method(),
            $request->except(['sign', 'b_merchant', 'b_api_config']),
            json_decode($response->getContent(), true),
            $response->getStatusCode(),
            $ip,
            (int)$duration
        );

        return $response;
    }

    /**
     * 返回错误响应
     */
    protected function error($message, $code = 1001)
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => null,
        ], 200);
    }
}
