<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * B端会员提现记录
 */
class BMemberWithdrawal extends Model
{
    protected $table = 'b_member_withdrawals';

    protected $fillable = [
        'account_id',
        'b_merchant_id',
        'member_user_id',
        'coin_type',
        'amount',
        'fee',
        'actual_amount',
        'to_address',
        'tx_hash',
        'chain',
        'bank_name',
        'bank_account',
        'account_name',
        'transfer_voucher',
        'status',
        'approved_at',
        'approved_by',
        'completed_at',
        'reject_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'fee' => 'decimal:6',
        'actual_amount' => 'decimal:6',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';
    const STATUS_REJECTED = 'rejected';

    const COIN_TYPE_USDT = 'usdt';
    const COIN_TYPE_CNY = 'cny';

    /**
     * 所属账户
     */
    public function account()
    {
        return $this->belongsTo(BMemberAccount::class, 'account_id');
    }

    /**
     * 所属B端商户
     */
    public function bMerchant()
    {
        return $this->belongsTo(BMerchant::class, 'b_merchant_id');
    }

    /**
     * 审核人
     */
    public function approvedBy()
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }
}
