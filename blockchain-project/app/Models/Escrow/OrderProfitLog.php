<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class OrderProfitLog extends Model
{
    protected $table = 'order_profit_logs';

    public $timestamps = false;

    protected $fillable = [
        'order_id', 'order_no', 'order_type', 'total_profit',
        'merchant_id', 'merchant_user_id', 'merchant_rate', 'merchant_profit',
        'general_agent_id', 'general_agent_user_id', 'general_agent_rate', 'general_agent_profit', 'general_agent_to',
        'agent_id', 'agent_user_id', 'agent_rate', 'agent_profit', 'agent_to',
        'platform_rate', 'platform_profit',
        'remark', 'created_at',
    ];

    protected $casts = [
        'total_profit' => 'decimal:6',
        'merchant_profit' => 'decimal:6',
        'general_agent_profit' => 'decimal:6',
        'agent_profit' => 'decimal:6',
        'platform_profit' => 'decimal:6',
        'merchant_rate' => 'decimal:2',
        'general_agent_rate' => 'decimal:2',
        'agent_rate' => 'decimal:2',
        'platform_rate' => 'decimal:2',
        'created_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(EscrowOrder::class, 'order_id');
    }

    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id');
    }

    public function merchantUser()
    {
        return $this->belongsTo(User::class, 'merchant_user_id', 'user_id');
    }
}
