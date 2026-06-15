<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RateConfig extends Model
{
    protected $table = 'rate_configs';

    protected $fillable = [
        'base_rate',
        'buy_float_rate',
        'sell_float_rate',
        'c2c_buy_float_rate',
        'c2c_sell_float_rate',
        'effective_at',
        'status',
        'created_by',
    ];

    protected $casts = [
        'base_rate' => 'decimal:4',
        'buy_float_rate' => 'decimal:4',
        'sell_float_rate' => 'decimal:4',
        'c2c_buy_float_rate' => 'decimal:4',
        'c2c_sell_float_rate' => 'decimal:4',
        'effective_at' => 'datetime',
    ];

    const STATUS_PENDING = 0;  // 待生效
    const STATUS_ACTIVE = 1;   // 已生效
    const STATUS_EXPIRED = 2;  // 已失效

    /**
     * 获取当前生效的汇率配置
     */
    public static function getCurrentRate()
    {
        return self::where('status', self::STATUS_ACTIVE)
            ->where(function($query) {
                $query->whereNull('effective_at')
                      ->orWhere('effective_at', '<=', now());
            })
            ->orderBy('effective_at', 'desc')
            ->first();
    }

    /**
     * 外汇平台买入汇率
     */
    public function getBuyRate()
    {
        return $this->base_rate * (1 + $this->buy_float_rate);
    }

    /**
     * 外汇平台卖出汇率
     */
    public function getSellRate()
    {
        return $this->base_rate * (1 - $this->sell_float_rate);
    }

    /**
     * C2C买入汇率
     */
    public function getC2cBuyRate()
    {
        $rate = $this->c2c_buy_float_rate ?? $this->buy_float_rate;
        return $this->base_rate * (1 + $rate);
    }

    /**
     * C2C卖出汇率
     */
    public function getC2cSellRate()
    {
        $rate = $this->c2c_sell_float_rate ?? $this->sell_float_rate;
        return $this->base_rate * (1 - $rate);
    }

    /**
     * 创建人
     */
    public function creator()
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }
}
