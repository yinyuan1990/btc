<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

/**
 * 平台收款账户
 * 用于承兑商打款
 */
class PlatformPaymentAccount extends Model
{
    protected $table = 'platform_payment_accounts';

    protected $fillable = [
        'account_type', 'bank_name', 'account_number', 'account_name',
        'qr_code_url', 'daily_limit', 'status', 'sort_order', 'remark'
    ];

    protected $casts = [
        'daily_limit' => 'decimal:2',
    ];

    const TYPE_BANK = 1;      // 银行卡
    const TYPE_ALIPAY = 2;    // 支付宝
    const TYPE_WECHAT = 3;    // 微信

    const STATUS_ACTIVE = 1;   // 启用
    const STATUS_INACTIVE = 0; // 停用

    public function getAccountTypeTextAttribute(): string
    {
        $map = [
            self::TYPE_BANK => '银行卡',
            self::TYPE_ALIPAY => '支付宝',
            self::TYPE_WECHAT => '微信',
        ];
        return $map[$this->account_type] ?? '未知';
    }

    public function getStatusTextAttribute(): string
    {
        return $this->status === self::STATUS_ACTIVE ? '启用' : '停用';
    }

    /**
     * 获取可用的收款账户
     */
    public static function getAvailableAccounts(int $accountType = null): \Illuminate\Database\Eloquent\Collection
    {
        $query = self::where('status', self::STATUS_ACTIVE)
            ->orderBy('sort_order');

        if ($accountType) {
            $query->where('account_type', $accountType);
        }

        return $query->get();
    }
}
