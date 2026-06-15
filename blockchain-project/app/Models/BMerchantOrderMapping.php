<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BMerchantOrderMapping extends Model
{
    protected $fillable = [
        'merchant_id',
        'merchant_user_id',
        'merchant_user_name',
        'order_id',
        'order_no',
    ];

    // 关联商户
    public function merchant()
    {
        return $this->belongsTo(BMerchant::class, 'merchant_id');
    }

    // 关联订单
    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }
}
