<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DepositRecord extends Model
{
    protected $table = 'deposit_records';

    protected $fillable = [
        'user_id',
        'chain',
        'tx_hash',
        'from_address',
        'to_address',
        'amount',
        'block_height',
        'confirmations',
        'status',
        'contract_tx_hash',
        'chain_verified',
        'chain_verify_result',
        'confirmed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'confirmed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';      // 确认中 / 待审核
    const STATUS_CONFIRMED = 'confirmed';  // 已确认/已入账
    const STATUS_FAILED = 'failed';        // 失败/驳回
}

