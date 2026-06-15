<?php

namespace App\Models\Escrow;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class GaCommissionSummary extends Model
{
    protected $table = 'ga_commission_summary';

    protected $fillable = [
        'merchant_id', 'user_id',
        'total_earned', 'total_paid', 'unpaid',
    ];

    protected $casts = [
        'total_earned' => 'decimal:6',
        'total_paid' => 'decimal:6',
        'unpaid' => 'decimal:6',
    ];

    public function merchant()
    {
        return $this->belongsTo(OtcMerchant::class, 'merchant_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }
}
