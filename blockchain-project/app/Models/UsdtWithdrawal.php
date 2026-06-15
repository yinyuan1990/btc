<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsdtWithdrawal extends Model
{
    protected $fillable = [
        'user_id',
        'address',
        'amount',
        'gas_fee',
        'total_amount',
        'status',
        'tx_hash',
        'reject_reason',
        'fail_reason',
        'approved_by',
        'approved_at',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:8',
        'gas_fee' => 'decimal:8',
        'total_amount' => 'decimal:8',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    // 状态常量
    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_REJECTED = 'rejected';
    const STATUS_FAILED = 'failed';

    // 关联用户
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // 关联审核人
    public function approver()
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    // 状态文本
    public function getStatusTextAttribute()
    {
        $statusMap = [
            self::STATUS_PENDING => '待审核',
            self::STATUS_PROCESSING => '处理中',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_REJECTED => '已拒绝',
            self::STATUS_FAILED => '转账失败',
        ];
        return $statusMap[$this->status] ?? '未知';
    }

    // 脱敏地址
    public function getMaskedAddressAttribute()
    {
        if (strlen($this->address) < 10) {
            return $this->address;
        }
        return substr($this->address, 0, 6) . '****' . substr($this->address, -4);
    }

    // 区块链浏览器链接
    public function getExplorerUrlAttribute()
    {
        if (!$this->tx_hash) {
            return null;
        }
        return 'https://bscscan.com/tx/' . $this->tx_hash;
    }

    // 作用域：待审核
    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    // 作用域：处理中
    public function scopeProcessing($query)
    {
        return $query->where('status', self::STATUS_PROCESSING);
    }

    // 作用域：已完成
    public function scopeCompleted($query)
    {
        return $query->where('status', self::STATUS_COMPLETED);
    }
}
