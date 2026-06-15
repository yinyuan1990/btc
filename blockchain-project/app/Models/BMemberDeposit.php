<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * B端会员充值记录
 */
class BMemberDeposit extends Model
{
    protected $table = 'b_member_deposits';

    protected $fillable = [
        'account_id',
        'b_merchant_id',
        'member_user_id',
        'coin_type',
        'amount',
        'from_address',
        'to_address',
        'tx_hash',
        'chain',
        'bank_name',
        'bank_account',
        'transfer_voucher',
        'status',
        'confirmed_at',
        'confirmed_by',
        'reject_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'confirmed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_CONFIRMED = 'confirmed';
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
     * 确认人
     */
    public function confirmedBy()
    {
        return $this->belongsTo(Admin::class, 'confirmed_by');
    }
}
