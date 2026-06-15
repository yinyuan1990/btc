<?php

namespace App\Services;

use App\Models\BMerchant;
use App\Models\BMerchantApiConfig;
use App\Models\CallbackLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

/**
 * 回调服务
 * 负责向B端商户发送回调通知，并实现重试机制
 */
class CallbackService
{
    /**
     * 重试延迟时间（秒）
     * 第1次失败：30秒后重试
     * 第2次失败：5分钟后重试
     * 第3次失败：30分钟后重试
     */
    const RETRY_DELAYS = [30, 300, 1800];

    /**
     * 最大重试次数
     */
    const MAX_RETRIES = 3;

    /**
     * 发送回调通知
     *
     * @param BMerchant $merchant B端商户
     * @param string $event 事件类型
     * @param array $data 回调数据
     * @return bool 是否成功
     */
    public function sendCallback(BMerchant $merchant, string $event, array $data): bool
    {
        try {
            // 获取API配置
            $apiConfig = BMerchantApiConfig::where('merchant_id', $merchant->id)->first();
            
            if (!$apiConfig || !$apiConfig->notify_url) {
                Log::warning('Callback skipped: no notify_url configured', [
                    'merchant_id' => $merchant->id,
                    'event' => $event,
                ]);
                return false;
            }

            // 准备回调数据
            $callbackData = array_merge($data, [
                'merchant_code' => $merchant->merchant_code,
                'event' => $event,
                'timestamp' => time(),
            ]);

            // 生成签名
            $callbackData['sign'] = $this->generateSignature($callbackData, $apiConfig->api_secret);

            // 创建回调日志
            $log = CallbackLog::create([
                'merchant_id' => $merchant->id,
                'order_id' => $data['order_id'] ?? null,
                'event' => $event,
                'callback_url' => $apiConfig->notify_url,
                'request_data' => json_encode($callbackData),
                'status' => 'pending',
                'retry_count' => 0,
            ]);

            // 发送回调
            $success = $this->doSendCallback($log, $apiConfig->notify_url, $callbackData);

            return $success;
        } catch (Exception $e) {
            Log::error('Send callback failed', [
                'merchant_id' => $merchant->id,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * 执行回调发送
     *
     * @param CallbackLog $log 回调日志
     * @param string $url 回调地址
     * @param array $data 回调数据
     * @return bool 是否成功
     */
    protected function doSendCallback(CallbackLog $log, string $url, array $data): bool
    {
        try {
            Log::info('Sending callback', [
                'log_id' => $log->id,
                'url' => $url,
                'event' => $log->event,
                'retry_count' => $log->retry_count,
            ]);

            // 发送HTTP POST请求
            $response = Http::timeout(10)
                ->post($url, $data);

            $responseBody = $response->body();
            $statusCode = $response->status();

            // 记录响应
            $log->response_data = $responseBody;

            // 判断是否成功
            $success = $statusCode >= 200 && $statusCode < 300;

            if ($success) {
                // 尝试解析响应JSON
                try {
                    $responseJson = $response->json();
                    // 检查业务状态码
                    if (isset($responseJson['code']) && $responseJson['code'] != 0) {
                        $success = false;
                    }
                } catch (Exception $e) {
                    // 响应不是JSON，只要HTTP状态码正常就认为成功
                }
            }

            if ($success) {
                // 回调成功
                $log->status = 'success';
                $log->completed_at = now();
                $log->save();

                Log::info('Callback sent successfully', [
                    'log_id' => $log->id,
                    'response' => $responseBody,
                ]);

                return true;
            } else {
                // 回调失败，安排重试
                $log->status = 'failed';
                $log->save();

                $this->scheduleRetry($log);

                Log::warning('Callback failed', [
                    'log_id' => $log->id,
                    'status_code' => $statusCode,
                    'response' => $responseBody,
                ]);

                return false;
            }
        } catch (Exception $e) {
            // 请求异常
            $log->status = 'failed';
            $log->response_data = $e->getMessage();
            $log->save();

            $this->scheduleRetry($log);

            Log::error('Callback request failed', [
                'log_id' => $log->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * 安排重试
     *
     * @param CallbackLog $log 回调日志
     */
    protected function scheduleRetry(CallbackLog $log): void
    {
        if ($log->retry_count < self::MAX_RETRIES) {
            $delay = self::RETRY_DELAYS[$log->retry_count] ?? self::RETRY_DELAYS[count(self::RETRY_DELAYS) - 1];
            $log->next_retry_at = now()->addSeconds($delay);
            $log->save();

            Log::info('Callback retry scheduled', [
                'log_id' => $log->id,
                'retry_count' => $log->retry_count,
                'next_retry_at' => $log->next_retry_at,
            ]);
        } else {
            // 达到最大重试次数，发送告警
            $this->alertAdmin($log);

            Log::error('Callback max retries reached', [
                'log_id' => $log->id,
                'merchant_id' => $log->merchant_id,
                'event' => $log->event,
            ]);
        }
    }

    /**
     * 重试失败的回调
     */
    public function retryFailedCallbacks(): void
    {
        // 查询需要重试的回调
        $logs = CallbackLog::where('status', 'failed')
            ->where('retry_count', '<', self::MAX_RETRIES)
            ->where('next_retry_at', '<=', now())
            ->orderBy('next_retry_at')
            ->limit(100) // 每次最多处理100个
            ->get();

        Log::info('Retrying failed callbacks', [
            'count' => $logs->count(),
        ]);

        foreach ($logs as $log) {
            try {
                // 增加重试次数
                $log->retry_count++;
                $log->save();

                // 解析请求数据
                $requestData = json_decode($log->request_data, true);

                // 重新发送
                $this->doSendCallback($log, $log->callback_url, $requestData);
            } catch (Exception $e) {
                Log::error('Retry callback failed', [
                    'log_id' => $log->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 生成签名
     *
     * @param array $params 参数
     * @param string $secret 密钥
     * @return string 签名
     */
    protected function generateSignature(array $params, string $secret): string
    {
        // 移除sign字段
        unset($params['sign']);

        // 按key排序
        ksort($params);

        // 拼接字符串
        $signStr = http_build_query($params) . '&secret=' . $secret;

        // MD5加密
        return md5($signStr);
    }

    /**
     * 发送告警给管理员
     *
     * @param CallbackLog $log 回调日志
     */
    protected function alertAdmin(CallbackLog $log): void
    {
        // TODO: 实现告警逻辑
        // 可以通过邮件、短信、钉钉等方式通知管理员
        
        Log::critical('Callback failed after max retries - Admin alert', [
            'log_id' => $log->id,
            'merchant_id' => $log->merchant_id,
            'event' => $log->event,
            'callback_url' => $log->callback_url,
            'retry_count' => $log->retry_count,
        ]);

        // 示例：发送邮件
        // Mail::to(config('app.admin_email'))->send(new CallbackFailedAlert($log));
    }

    /**
     * 记录回调日志
     *
     * @param int $merchantId 商户ID
     * @param string $event 事件类型
     * @param array $data 数据
     * @param bool $success 是否成功
     * @param string $response 响应内容
     */
    public function logCallback(int $merchantId, string $event, array $data, bool $success, string $response): void
    {
        try {
            CallbackLog::create([
                'merchant_id' => $merchantId,
                'order_id' => $data['order_id'] ?? null,
                'event' => $event,
                'callback_url' => $data['callback_url'] ?? '',
                'request_data' => json_encode($data),
                'response_data' => $response,
                'status' => $success ? 'success' : 'failed',
                'retry_count' => 0,
                'completed_at' => $success ? now() : null,
            ]);
        } catch (Exception $e) {
            Log::error('Log callback failed', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
