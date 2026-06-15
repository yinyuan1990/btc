<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class WithdrawOrder extends Model
{
    protected $table = 'cny_withdrawals';

    protected $fillable = [
        'merchant_id', 'amount', 'fee', 'actual_amount', 'payment_method',
        'payment_account', 'account_name', 'account_number_masked', 'status',
        'reject_reason', 'fail_reason', 'payment_voucher', 'approved_by',
        'approved_at', 'completed_at'
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'actual_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    const STATUS_PENDING = 'pending';      // 待审核
    const STATUS_PROCESSING = 'processing';   // 处理中
    const STATUS_COMPLETED = 'completed';    // 已完成
    const STATUS_REJECTED = 'rejected';     // 已拒绝
    const STATUS_FAILED = 'failed';       // 失败

    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id');
    }

    public function getStatusTextAttribute(): string
    {
        $map = [
            self::STATUS_PENDING => '待审核',
            self::STATUS_PROCESSING => '处理中',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_REJECTED => '已拒绝',
            self::STATUS_FAILED => '失败',
        ];
        return $map[$this->status] ?? '未知';
    }
}
