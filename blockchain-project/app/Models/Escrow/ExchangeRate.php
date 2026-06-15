<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    protected $table = 'exchange_rates';

    protected $fillable = ['source', 'pair', 'base_rate', 'float_rate', 'final_rate'];

    protected $casts = [
        'base_rate' => 'decimal:6',
        'float_rate' => 'decimal:6',
        'final_rate' => 'decimal:6',
    ];

    public static function getLatest(string $pair = 'USDT/CNY'): ?self
    {
        return self::where('pair', $pair)->latest()->first();
    }

    public static function updateRate(float $baseRate, float $floatRate = 0.0005): self
    {
        $finalRate = bcmul($baseRate, bcadd('1', $floatRate, 6), 6);

        return self::create([
            'source' => 'okx',
            'pair' => 'USDT/CNY',
            'base_rate' => $baseRate,
            'float_rate' => $floatRate,
            'final_rate' => $finalRate,
        ]);
    }
}
