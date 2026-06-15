<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class ProfitShareLog extends Model
{
    protected $table = 'profit_share_logs';

    protected $fillable = [
        'order_id', 'address', 'amount', 'tx_hash', 'status', 'error_msg'
    ];

    protected $casts = [
        'amount' => 'decimal:6',
    ];

    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }
}
