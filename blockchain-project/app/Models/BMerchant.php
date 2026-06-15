<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BMerchant extends Model
{
    protected $table = 'b_merchants';

    protected $fillable = [
        'merchant_no',
        'merchant_name',
        'email',
        'phone',
        'website',
        'whatsapp',
        'telegram',
        'buy_fee_rate',
        'sell_fee_rate',
        'status',
    ];

    protected $casts = [
        'buy_fee_rate' => 'decimal:4',
        'sell_fee_rate' => 'decimal:4',
    ];

    public function apiConfig()
    {
        return $this->hasOne(BMerchantApiConfig::class, 'merchant_id');
    }

    public function orders()
    {
        return $this->hasMany(EscrowOrder::class, 'b_merchant_id');
    }
}
