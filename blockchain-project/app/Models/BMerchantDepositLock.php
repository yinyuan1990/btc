<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * B端商户保证金锁定记录模型
 */
class BMerchantDepositLock extends Model
{
    protected $table = 'b_merchant_deposit_locks';

    protected $fillable = [
        'merchant_id',
        'order_id',
        'amount',
        'status',
        'released_at',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
        'released_at' => 'datetime',
    ];

    /**
     * 关联商户
     */
    public function merchant()
    {
        return $this->belongsTo(BMerchant::class, 'merchant_id');
    }

    /**
     * 关联订单
     */
    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    /**
     * 是否已锁定
     */
    public function isLocked(): bool
    {
        return $this->status === 'locked';
    }

    /**
     * 是否已释放
     */
    public function isReleased(): bool
    {
        return $this->status === 'released';
    }

    /**
     * 作用域：按商户查询
     */
    public function scopeByMerchant($query, int $merchantId)
    {
        return $query->where('merchant_id', $merchantId);
    }

    /**
     * 作用域：按订单查询
     */
    public function scopeByOrder($query, int $orderId)
    {
        return $query->where('order_id', $orderId);
    }

    /**
     * 作用域：按状态查询
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * 作用域：已锁定的记录
     */
    public function scopeLocked($query)
    {
        return $query->where('status', 'locked');
    }

    /**
     * 作用域：已释放的记录
     */
    public function scopeReleased($query)
    {
        return $query->where('status', 'released');
    }
}
