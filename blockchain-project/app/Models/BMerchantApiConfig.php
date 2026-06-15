<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class BMerchantApiConfig extends Model
{
    protected $fillable = [
        'merchant_id',
        'api_key',
        'api_secret',
        'ip_whitelist',
        'notify_url',
        'enabled',
        'last_used_at',
    ];

    protected $casts = [
        'ip_whitelist' => 'array',
        'enabled' => 'boolean',
        'last_used_at' => 'datetime',
    ];

    protected $hidden = [
        'api_secret',
    ];

    // 关联商户
    public function merchant()
    {
        return $this->belongsTo(BMerchant::class, 'merchant_id');
    }

    // 生成API密钥
    public static function generateApiKey()
    {
        return 'bm_' . Str::random(32);
    }

    // 生成API密钥
    public static function generateApiSecret()
    {
        return Str::random(64);
    }

    // 验证签名
    public function verifySign($params, $sign)
    {
        // 移除sign参数
        unset($params['sign']);
        
        // 按key排序
        ksort($params);
        
        // 拼接字符串
        $signStr = http_build_query($params) . '&secret=' . $this->api_secret;
        
        // MD5加密
        $expectedSign = md5($signStr);
        
        return $sign === $expectedSign;
    }

    // 验证IP白名单
    public function verifyIp($ip)
    {
        if (empty($this->ip_whitelist)) {
            return true; // 未设置白名单，允许所有IP
        }
        
        return in_array($ip, $this->ip_whitelist);
    }

    // 验证时间戳（防止重放攻击）
    public function verifyTimestamp($timestamp)
    {
        $now = time();
        $diff = abs($now - $timestamp);
        
        // 允许5分钟误差
        return $diff <= 300;
    }

    // 更新最后使用时间
    public function updateLastUsed()
    {
        $this->last_used_at = now();
        $this->save();
    }
}
