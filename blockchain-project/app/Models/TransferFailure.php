<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TransferFailure extends Model
{
    protected $fillable = [
        'order_id', 'order_no', 'scene', 'to_address', 'amount',
        'error_message', 'status', 'resolved_tx_hash', 'resolved_by',
        'admin_note', 'retry_count', 'resolved_at',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'resolved_at' => 'datetime',
    ];

    const STATUS_PENDING  = 'pending';
    const STATUS_RETRYING = 'retrying';
    const STATUS_RESOLVED = 'resolved';
    const STATUS_IGNORED  = 'ignored';

    public function order()
    {
        return $this->belongsTo(\App\Models\Escrow\EscrowOrder::class, 'order_id');
    }
}
