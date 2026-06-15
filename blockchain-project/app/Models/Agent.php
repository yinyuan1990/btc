<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Agent extends Model
{
    protected $table = 'agents';

    protected $fillable = [
        'user_id',
        'agent_code',
        'level',
        'commission_rate',
        'total_commission',
        'available_balance',
        'frozen_balance',
        'status',
    ];

    protected $casts = [
        'commission_rate' => 'decimal:4',
        'total_commission' => 'decimal:2',
        'available_balance' => 'decimal:2',
        'frozen_balance' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function commissions()
    {
        return $this->hasMany(AgentCommission::class, 'agent_id');
    }
}
