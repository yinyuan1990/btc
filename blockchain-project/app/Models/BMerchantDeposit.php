<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * B端商户保证金充提记录模型
 */
class BMerchantDeposit extends Model
{
    protected $table = 'b_merchant_deposits';

    protected $fillable = [
        'merchant_id',
        'type',
        'amount',
        'address',
        'tx_hash',
        'status',
        'fee',
        'remark',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
        'fee' => 'decimal:8',
        'completed_at' => 'datetime',
    ];

    /**
     * 关联商户
     */
    public function merchant()
    {
        return $this->belongsTo(BMerchant::class, 'merchant_id');
    }

    /**
     * 是否为充值
     */
    public function isDeposit(): bool
    {
        return $this->type === 'deposit';
    }

    /**
     * 是否为提现
     */
    public function isWithdraw(): bool
    {
        return $this->type === 'withdraw';
    }

    /**
     * 是否待处理
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * 是否处理中
     */
    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    /**
     * 是否已完成
     */
    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * 是否已拒绝
     */
    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    /**
     * 作用域：按商户查询
     */
    public function scopeByMerchant($query, int $merchantId)
    {
        return $query->where('merchant_id', $merchantId);
    }

    /**
     * 作用域：按类型查询
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    /**
     * 作用域：按状态查询
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * 作用域：充值记录
     */
    public function scopeDeposits($query)
    {
        return $query->where('type', 'deposit');
    }

    /**
     * 作用域：提现记录
     */
    public function scopeWithdraws($query)
    {
        return $query->where('type', 'withdraw');
    }
}
