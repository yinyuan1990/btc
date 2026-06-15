<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WithdrawalRecord extends Model
{
    protected $table = 'withdrawal_records';

    protected $fillable = [
        'user_id',
        'chain',
        'to_address',
        'amount',
        'gas_fee',
        'actual_amount',
        'tx_hash',
        'status',
        'admin_id',
        'reject_reason',
        'approved_at',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'gas_fee' => 'decimal:6',
        'actual_amount' => 'decimal:6',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';      // 待审核
    const STATUS_APPROVED = 'approved';    // 审核通过，待链上处理
    const STATUS_PROCESSING = 'processing';// 链上处理中
    const STATUS_COMPLETED = 'completed';  // 已完成
    const STATUS_REJECTED = 'rejected';    // 已拒绝
}

