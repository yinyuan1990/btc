<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MerchantRateConfig extends Model
{
    protected $table = 'merchant_rate_configs';

    protected $fillable = [
        'merchant_id',
        'payment_method',
        'buy_rate',
        'sell_rate',
        'status',
    ];

    protected $casts = [
        'buy_rate' => 'decimal:4',
        'sell_rate' => 'decimal:4',
    ];

    const STATUS_DISABLED = 0;
    const STATUS_ENABLED = 1;

    /**
     * 承兑商
     */
    public function merchant()
    {
        return $this->belongsTo(\App\Models\Escrow\OtcMerchant::class, 'merchant_id');
    }

    /**
     * 获取承兑商专属汇率
     */
    public static function getMerchantRate($merchantId, $paymentMethod = null)
    {
        $query = self::where('merchant_id', $merchantId)
            ->where('status', self::STATUS_ENABLED);

        if ($paymentMethod) {
            $query->where(function($q) use ($paymentMethod) {
                $q->where('payment_method', $paymentMethod)
                  ->orWhereNull('payment_method');
            });
        }

        return $query->first();
    }
}
