<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $table = 'escrow_orders';

    protected $fillable = [
        'order_no',
        'listing_id',
        'merchant_id',
        'member_id',
        'coin_name',
        'usdt_amount',
        'cny_amount',
        'exchange_rate',
        'order_type',
        'status',
        'lock_time',
        'pay_time',
        'complete_time',
    ];

    protected $casts = [
        'usdt_amount' => 'decimal:8',
        'cny_amount' => 'decimal:8',
        'exchange_rate' => 'decimal:8',
        'lock_time' => 'datetime',
        'pay_time' => 'datetime',
        'complete_time' => 'datetime',
    ];

    // 关联会员
    public function member()
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    // 关联承兑商
    public function merchant()
    {
        return $this->belongsTo(User::class, 'merchant_id');
    }

    // 状态文本
    public function getStatusTextAttribute()
    {
        $statusMap = [
            0 => '待匹配',
            1 => '已锁定',
            2 => '已付款',
            3 => '已完成',
            4 => '已取消',
            5 => '仲裁中',
        ];
        return $statusMap[$this->status] ?? '未知';
    }

    // 类型文本
    public function getTypeTextAttribute()
    {
        return $this->order_type === 1 ? '买入' : '卖出';
    }
}
