<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class ProfitShareConfig extends Model
{
    protected $table = 'profit_share_configs';

    protected $fillable = [
        'addresses', 'rates'
    ];
}
