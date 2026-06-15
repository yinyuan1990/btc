<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class GaCommissionLog extends Model
{
    protected $table = 'ga_commission_logs';

    protected $fillable = [
        'merchant_id', 'user_id', 'order_id', 'order_no',
        'amount', 'type', 'remark',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
    ];

    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }
}
