<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AssetLog extends Model
{
    protected $table = 'asset_logs';

    public $timestamps = true;

    protected $fillable = [
        'user_id', 'asset_type', 'change_type', 'amount',
        'before_balance', 'after_balance', 'order_id', 'remark',
        'created_at', 'updated_at'
    ];

    protected $casts = [
        'amount' => 'decimal:6',
        'before_balance' => 'decimal:6',
        'after_balance' => 'decimal:6',
        'created_at' => 'datetime',
    ];

    // 会员变动类型
    const TYPE_ADD = 'ADD';
    const TYPE_DEDUCT = 'DEDUCT';
    const TYPE_FREEZE = 'FREEZE';
    const TYPE_UNFREEZE = 'UNFREEZE';

    // 承兑商保证金变动类型
    const TYPE_DEPOSIT_IN = 'DEPOSIT_IN';          // 保证金充入
    const TYPE_DEPOSIT_OUT = 'DEPOSIT_OUT';        // 保证金提取
    const TYPE_ORDER_RELEASE = 'ORDER_RELEASE';    // 订单释放(减)
    const TYPE_ORDER_RECEIVE = 'ORDER_RECEIVE';    // 订单收入(加)
    const TYPE_PROFIT = 'PROFIT';                  // 利润分成
    const TYPE_AGENT_PROFIT = 'AGENT_PROFIT';      // 代理分润
    const TYPE_GENERAL_AGENT_PROFIT = 'GA_PROFIT'; // 总代理分润

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    public function getChangeTypeTextAttribute(): string
    {
        $map = [
            self::TYPE_ADD => '增加',
            self::TYPE_DEDUCT => '扣除',
            self::TYPE_FREEZE => '冻结',
            self::TYPE_UNFREEZE => '解冻',
            self::TYPE_DEPOSIT_IN => '保证金充入',
            self::TYPE_DEPOSIT_OUT => '保证金提取',
            self::TYPE_ORDER_RELEASE => '订单释放',
            self::TYPE_ORDER_RECEIVE => '订单收入',
            self::TYPE_PROFIT => '利润分成',
            self::TYPE_AGENT_PROFIT => '代理分润',
            self::TYPE_GENERAL_AGENT_PROFIT => '总代理分润',
        ];
        return $map[$this->change_type] ?? $this->change_type;
    }
}
