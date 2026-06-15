<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class MerchantListing extends Model
{
    protected $table = 'merchant_listings';

    protected $fillable = [
        'merchant_id', 'type', 'payment_method', 'price', 'min_amount', 'max_amount',
        'available_amount', 'traded_amount', 'status'
    ];

    protected $casts = [
        'price' => 'decimal:4',
        'min_amount' => 'decimal:2',
        'max_amount' => 'decimal:2',
        'available_amount' => 'decimal:6',
        'traded_amount' => 'decimal:6',
    ];

    const TYPE_BUY = 1;   // 承兑商买入USDT（会员卖）
    const TYPE_SELL = 2;  // 承兑商卖出USDT（会员买）

    const STATUS_ACTIVE = 1;
    const STATUS_INACTIVE = 0;

    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeBuyListings($query)
    {
        return $query->where('type', self::TYPE_BUY);
    }

    public function scopeSellListings($query)
    {
        return $query->where('type', self::TYPE_SELL);
    }

    public function hasAvailableAmount(float $amount): bool
    {
        return bccomp($this->available_amount, $amount, 6) >= 0;
    }
}
