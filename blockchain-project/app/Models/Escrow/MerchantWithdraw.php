<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class MerchantWithdraw extends Model
{
    protected $table = 'merchant_withdraws';

    protected $fillable = [
        'merchant_id',
        'amount',
        'wallet_address',
        'tx_hash',
        'status',
        'processed_at',
        'completed_at',
        'remark',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'processed_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    /**
     * 关联承兑商
     */
    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id', 'merchant_id');
    }
}
