<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 智能合约交易记录模型
 */
class SmartContractTransaction extends Model
{
    protected $table = 'smart_contract_transactions';

    protected $fillable = [
        'order_id',
        'tx_hash',
        'action',
        'from_address',
        'to_address',
        'amount',
        'gas_used',
        'gas_price',
        'status',
        'confirmation_count',
        'error_message',
        'confirmed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
        'gas_used' => 'integer',
        'gas_price' => 'integer',
        'confirmation_count' => 'integer',
        'confirmed_at' => 'datetime',
    ];

    /**
     * 关联订单
     */
    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    /**
     * 获取BSCScan链接
     */
    public function getBscscanUrlAttribute(): string
    {
        $baseUrl = config('blockchain.bsc.bscscan_url', 'https://bscscan.com');
        return $baseUrl . '/tx/' . $this->tx_hash;
    }

    /**
     * 是否已确认
     */
    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    /**
     * 是否失败
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * 是否待确认
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * 作用域：按订单查询
     */
    public function scopeByOrder($query, int $orderId)
    {
        return $query->where('order_id', $orderId);
    }

    /**
     * 作用域：按操作类型查询
     */
    public function scopeByAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    /**
     * 作用域：按状态查询
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }
}
