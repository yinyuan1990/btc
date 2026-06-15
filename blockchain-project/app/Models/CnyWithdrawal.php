<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class CnyWithdrawal extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'merchant_id',
        'amount',
        'fee',
        'actual_amount',
        'payment_method',
        'payment_account',
        'account_name',
        'account_number_masked',
        'status',
        'reject_reason',
        'fail_reason',
        'payment_voucher',
        'approved_by',
        'approved_at',
        'completed_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'actual_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    // 状态常量
    const STATUS_PENDING = 'pending';
    const STATUS_PROCESSING = 'processing';
    const STATUS_COMPLETED = 'completed';
    const STATUS_REJECTED = 'rejected';
    const STATUS_FAILED = 'failed';

    // 支付方式常量
    const PAYMENT_BANK = 'bank';
    const PAYMENT_ALIPAY = 'alipay';
    const PAYMENT_WECHAT = 'wechat';

    // 关联承兑商
    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id');
    }

    // 关联审核人
    public function approver()
    {
        return $this->belongsTo(Admin::class, 'approved_by');
    }

    // 加密存储收款账户
    public function setPaymentAccountAttribute($value)
    {
        $this->attributes['payment_account'] = Crypt::encryptString($value);
    }

    // 解密收款账户
    public function getPaymentAccountAttribute($value)
    {
        try {
            return Crypt::decryptString($value);
        } catch (\Exception $e) {
            return null;
        }
    }

    // 状态文本
    public function getStatusTextAttribute()
    {
        $statusMap = [
            self::STATUS_PENDING => '待审核',
            self::STATUS_PROCESSING => '处理中',
            self::STATUS_COMPLETED => '已完成',
            self::STATUS_REJECTED => '已拒绝',
            self::STATUS_FAILED => '打款失败',
        ];
        return $statusMap[$this->status] ?? '未知';
    }

    // 支付方式文本
    public function getPaymentMethodTextAttribute()
    {
        $methodMap = [
            self::PAYMENT_BANK => '银行卡',
            self::PAYMENT_ALIPAY => '支付宝',
            self::PAYMENT_WECHAT => '微信',
        ];
        return $methodMap[$this->payment_method] ?? '未知';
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
