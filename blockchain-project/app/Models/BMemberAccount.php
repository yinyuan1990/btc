<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * B端会员账户模型
 */
class BMemberAccount extends Model
{
    protected $table = 'b_member_accounts';

    protected $fillable = [
        'b_merchant_id',
        'member_user_id',
        'member_user_name',
        'member_phone',
        'member_id_card',
        'usdt_balance',
        'usdt_frozen',
        'cny_balance',
        'cny_frozen',
        'total_buy_amount',
        'total_sell_amount',
        'total_orders',
        'status',
        'last_trade_at',
    ];

    protected $casts = [
        'usdt_balance' => 'decimal:6',
        'usdt_frozen' => 'decimal:6',
        'cny_balance' => 'decimal:2',
        'cny_frozen' => 'decimal:2',
        'total_buy_amount' => 'decimal:6',
        'total_sell_amount' => 'decimal:6',
        'last_trade_at' => 'datetime',
    ];

    const STATUS_ACTIVE = 'active';
    const STATUS_FROZEN = 'frozen';
    const STATUS_DISABLED = 'disabled';

    /**
     * 所属B端商户
     */
    public function bMerchant()
    {
        return $this->belongsTo(BMerchant::class, 'b_merchant_id');
    }

    /**
     * 余额变动日志
     */
    public function balanceLogs()
    {
        return $this->hasMany(BMemberBalanceLog::class, 'account_id');
    }

    /**
     * 充值记录
     */
    public function deposits()
    {
        return $this->hasMany(BMemberDeposit::class, 'account_id');
    }

    /**
     * 提现记录
     */
    public function withdrawals()
    {
        return $this->hasMany(BMemberWithdrawal::class, 'account_id');
    }

    /**
     * 订单记录
     */
    public function orders()
    {
        return $this->hasMany(EscrowOrder::class, 'b_member_account_id');
    }

    /**
     * 检查账户是否激活
     */
    public function isActive()
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * 检查USDT余额是否充足
     */
    public function hasEnoughUsdt($amount)
    {
        return bccomp($this->usdt_balance, (string)$amount, 6) >= 0;
    }

    /**
     * 检查CNY余额是否充足
     */
    public function hasEnoughCny($amount)
    {
        return bccomp($this->cny_balance, (string)$amount, 2) >= 0;
    }

    /**
     * 冻结USDT
     */
    public function freezeUsdt($amount)
    {
        if (!$this->hasEnoughUsdt($amount)) {
            throw new \Exception('USDT余额不足');
        }

        $this->usdt_balance = bcsub($this->usdt_balance, (string)$amount, 6);
        $this->usdt_frozen = bcadd($this->usdt_frozen, (string)$amount, 6);
        $this->save();
    }

    /**
     * 解冻USDT
     */
    public function unfreezeUsdt($amount)
    {
        $this->usdt_balance = bcadd($this->usdt_balance, (string)$amount, 6);
        $this->usdt_frozen = bcsub($this->usdt_frozen, (string)$amount, 6);
        $this->save();
    }

    /**
     * 扣除冻结的USDT
     */
    public function deductFrozenUsdt($amount)
    {
        $this->usdt_frozen = bcsub($this->usdt_frozen, (string)$amount, 6);
        $this->save();
    }

    /**
     * 增加USDT余额
     */
    public function addUsdt($amount)
    {
        $this->usdt_balance = bcadd($this->usdt_balance, (string)$amount, 6);
        $this->save();
    }

    /**
     * 冻结CNY
     */
    public function freezeCny($amount)
    {
        if (!$this->hasEnoughCny($amount)) {
            throw new \Exception('CNY余额不足');
        }

        $this->cny_balance = bcsub($this->cny_balance, (string)$amount, 2);
        $this->cny_frozen = bcadd($this->cny_frozen, (string)$amount, 2);
        $this->save();
    }

    /**
     * 解冻CNY
     */
    public function unfreezeCny($amount)
    {
        $this->cny_balance = bcadd($this->cny_balance, (string)$amount, 2);
        $this->cny_frozen = bcsub($this->cny_frozen, (string)$amount, 2);
        $this->save();
    }

    /**
     * 扣除冻结的CNY
     */
    public function deductFrozenCny($amount)
    {
        $this->cny_frozen = bcsub($this->cny_frozen, (string)$amount, 2);
        $this->save();
    }

    /**
     * 增加CNY余额
     */
    public function addCny($amount)
    {
        $this->cny_balance = bcadd($this->cny_balance, (string)$amount, 2);
        $this->save();
    }
}
