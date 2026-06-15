<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OtcMerchant extends Model
{
    use SoftDeletes;

    protected $table = 'otc_merchants';

    protected $fillable = [
        'user_id', 'wallet_address', 'deposit_amount', 'deposit_time',
        'deposit_tx_hash', 'withdraw_request_time', 'status', 'kyc_status', 
        'real_name', 'id_card', 'id_card_front', 'id_card_back', 'id_card_hand',
        'business_license', 'total_trade_amount', 'total_trade_count', 
        'admin_note', 'global_switch_status',
        'buy_fee_rate', 'sell_fee_rate',
        'is_general_agent',
    ];

    protected $casts = [
        'deposit_amount' => 'decimal:6',
        'total_trade_amount' => 'decimal:2',
        'deposit_time' => 'datetime',
        'withdraw_request_time' => 'datetime',
        'buy_fee_rate' => 'decimal:3',
        'sell_fee_rate' => 'decimal:3',
        'is_general_agent' => 'boolean',
    ];

    const STATUS_PENDING = 0;
    const STATUS_ACTIVE = 1;
    const STATUS_REJECTED = 2;  // 审核拒绝
    const STATUS_FROZEN = 3;    // 冻结（有期限）
    const STATUS_CANCELLED = 4; // 注销
    const STATUS_BANNED = 5;    // 封禁（永久）

    const KYC_PENDING = 0;
    const KYC_VERIFIED = 1;

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function listings()
    {
        return $this->hasMany(MerchantListing::class, 'merchant_id');
    }

    public function orders()
    {
        return $this->hasMany(EscrowOrder::class, 'merchant_id');
    }

    public function pendingOrders()
    {
        return $this->orders()->whereNotIn('status', [
            EscrowOrder::STATUS_COMPLETED,
            EscrowOrder::STATUS_CANCELLED
        ]);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function canWithdrawDeposit(): bool
    {
        if (!$this->withdraw_request_time) {
            return false;
        }
        $waitHours = 72;
        $canWithdrawAt = $this->withdraw_request_time->addHours($waitHours);
        return now()->gte($canWithdrawAt) && $this->pendingOrders()->count() === 0;
    }
}
