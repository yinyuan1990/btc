<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * B端会员余额变动日志
 */
class BMemberBalanceLog extends Model
{
    protected $table = 'b_member_balance_logs';

    protected $fillable = [
        'account_id',
        'coin_type',
        'amount',
        'balance_before',
        'balance_after',
        'type',
        'memo',
        'related_id',
        'related_type',
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'balance_before' => 'decimal:6',
        'balance_after' => 'decimal:6',
    ];

    // 变动类型常量
    const TYPE_DEPOSIT = 'deposit'; // 充值
    const TYPE_WITHDRAWAL = 'withdrawal'; // 提现
    const TYPE_ORDER_FREEZE = 'order_freeze'; // 订单冻结
    const TYPE_ORDER_UNFREEZE = 'order_unfreeze'; // 订单解冻
    const TYPE_ORDER_DEDUCT = 'order_deduct'; // 订单扣除
    const TYPE_ORDER_INCOME = 'order_income'; // 订单收入
    const TYPE_FEE = 'fee'; // 手续费
    const TYPE_REFUND = 'refund'; // 退款
    const TYPE_ADMIN_ADJUST = 'admin_adjust'; // 管理员调整

    /**
     * 所属账户
     */
    public function account()
    {
        return $this->belongsTo(BMemberAccount::class, 'account_id');
    }
}
