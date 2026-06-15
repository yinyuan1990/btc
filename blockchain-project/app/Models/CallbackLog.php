<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 回调日志模型
 */
class CallbackLog extends Model
{
    protected $table = 'callback_logs';

    protected $fillable = [
        'merchant_id',
        'order_id',
        'event',
        'callback_url',
        'request_data',
        'response_data',
        'status',
        'retry_count',
        'next_retry_at',
        'completed_at',
    ];

    protected $casts = [
        'retry_count' => 'integer',
        'next_retry_at' => 'datetime',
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
     * 关联订单
     */
    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    /**
     * 是否成功
     */
    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    /**
     * 是否失败
     */
    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    /**
     * 是否待处理
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * 是否需要重试
     */
    public function needsRetry(): bool
    {
        return $this->isFailed() 
            && $this->retry_count < 3 
            && $this->next_retry_at 
            && $this->next_retry_at->isPast();
    }

    /**
     * 作用域：按商户查询
     */
    public function scopeByMerchant($query, int $merchantId)
    {
        return $query->where('merchant_id', $merchantId);
    }

    /**
     * 作用域：按事件类型查询
     */
    public function scopeByEvent($query, string $event)
    {
        return $query->where('event', $event);
    }

    /**
     * 作用域：按状态查询
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    /**
     * 作用域：需要重试的回调
     */
    public function scopeNeedsRetry($query)
    {
        return $query->where('status', 'failed')
            ->where('retry_count', '<', 3)
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now());
    }
}
