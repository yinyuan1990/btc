<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BMerchantApiLog extends Model
{
    protected $fillable = [
        'merchant_id',
        'api_key',
        'endpoint',
        'method',
        'request_params',
        'response_data',
        'response_code',
        'ip',
        'duration',
    ];

    protected $casts = [
        'request_params' => 'array',
        'response_data' => 'array',
    ];

    // 关联商户
    public function merchant()
    {
        return $this->belongsTo(BMerchant::class, 'merchant_id');
    }

    // 记录API调用
    public static function logApiCall($merchantId, $apiKey, $endpoint, $method, $requestParams, $responseData, $responseCode, $ip, $duration)
    {
        return self::create([
            'merchant_id' => $merchantId,
            'api_key' => $apiKey,
            'endpoint' => $endpoint,
            'method' => $method,
            'request_params' => $requestParams,
            'response_data' => $responseData,
            'response_code' => $responseCode,
            'ip' => $ip,
            'duration' => $duration,
        ]);
    }
}
