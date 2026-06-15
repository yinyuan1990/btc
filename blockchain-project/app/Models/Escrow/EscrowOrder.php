<?php

namespace App\Models\Escrow;

use App\Models\ForexPlatform;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class EscrowOrder extends Model
{
    protected $table = 'escrow_orders';

    protected $fillable = [
        'order_no', 'member_id', 'merchant_id', 'match_order_id', 'match_listing_id', 'order_type', 'usdt_amount',
        'cny_amount', 'price', 'listing_price', 'fee', 'pay_type', 'status', 'is_arbitrated', 'chain_order_id',
        'chain_tx_hash', 'timeout_at', 'locked_at', 'paid_at', 'completed_at', 'cancelled_at',
        'arbitration_reason', 'arbitration_admin_id', 'admin_note',
        'forex_order_id', 'forex_wallet', 'source', 'pool_type', 'on_chain_fee',
        'forex_platform_id', 'actual_amount',
        'seller_name', 'seller_account', 'seller_bank', 'seller_qr_code',
        'buyer_name',
        'payment_proof',
    ];

    protected $casts = [
        'usdt_amount' => 'decimal:6',
        'cny_amount' => 'decimal:2',
        'price' => 'decimal:4',
        'fee' => 'decimal:6',
        'actual_amount' => 'decimal:6',
        'is_arbitrated' => 'boolean',
        'timeout_at' => 'datetime',
        'locked_at' => 'datetime',
        'paid_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /**
     * 状态转换规则定义
     * 格式: [当前状态 => [允许转换到的状态列表]]
     */
    const STATUS_TRANSITIONS = [
        self::STATUS_PENDING => [self::STATUS_LOCKED, self::STATUS_CANCELLED],
        self::STATUS_LOCKED => [self::STATUS_PAID, self::STATUS_CANCELLED, self::STATUS_ARBITRATING],
        self::STATUS_PAID => [self::STATUS_COMPLETED, self::STATUS_ARBITRATING],
        self::STATUS_COMPLETED => [],
        self::STATUS_CANCELLED => [],
        self::STATUS_ARBITRATING => [self::STATUS_COMPLETED],
    ];

    const TYPE_BUY = 1;   // 会员买USDT
    const TYPE_SELL = 2;  // 会员卖USDT

    const STATUS_PENDING = 0;      // 待匹配
    const STATUS_LOCKED = 1;       // 已锁定
    const STATUS_PAID = 2;         // 已付款
    const STATUS_COMPLETED = 3;    // 已完成
    const STATUS_CANCELLED = 4;    // 已取消
    const STATUS_ARBITRATING = 5;  // 仲裁中

    public function member()
    {
        return $this->belongsTo(User::class, 'member_id', 'user_id');
    }

    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id', 'id');
    }

    public function forexPlatform()
    {
        return $this->belongsTo(ForexPlatform::class, 'forex_platform_id', 'id');
    }

    public function chats()
    {
        return $this->hasMany(OrderChat::class, 'order_id');
    }

    public function proofs()
    {
        return $this->hasMany(OrderProof::class, 'order_id');
    }

    public static function generateOrderNo(): string
    {
        return 'OTC' . date('YmdHis') . mt_rand(1000, 9999);
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_LOCKED]);
    }

    public function canRelease(): bool
    {
        return in_array($this->status, [self::STATUS_LOCKED, self::STATUS_PAID]);
    }

    public function canArbitrate(): bool
    {
        return in_array($this->status, [self::STATUS_LOCKED, self::STATUS_PAID]);
    }

    public function getStatusTextAttribute(): string
    {
        $map = [
            self::STATUS_PENDING => '待匹配',
            self::STATUS_LOCKED => '已锁定',
            self::STATUS_PAID => '已付款',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_CANCELLED => '已取消',
            self::STATUS_ARBITRATING => '仲裁中',
        ];
        return $map[$this->status] ?? '未知';
    }

    /**
     * 检查是否可以转换到目标状态
     */
    public function canTransitionTo(int $targetStatus): bool
    {
        $allowedTransitions = self::STATUS_TRANSITIONS[$this->status] ?? [];
        return in_array($targetStatus, $allowedTransitions);
    }

    /**
     * 检查订单是否已超时
     */
    public function isTimeout(): bool
    {
        if (!$this->timeout_at) {
            return false;
        }
        return now()->gte($this->timeout_at);
    }

    /**
     * 检查订单是否处于终态
     */
    public function isFinalStatus(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED]);
    }

    /**
     * 检查用户是否有权访问此订单
     */
    public function canAccessBy(int $userId): bool
    {
        return $this->member_id === $userId || 
               ($this->merchant && $this->merchant->user_id === $userId);
    }
}
