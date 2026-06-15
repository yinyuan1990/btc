<?php

namespace App\Models\Escrow;

use Illuminate\Database\Eloquent\Model;

class ProfitShare extends Model
{
    const STATUS_PENDING = 'pending';
    const STATUS_COMPLETED = 'completed';
    const STATUS_FAILED = 'failed';

    protected $table = 'profit_shares';

    protected $fillable = [
        'addresses', 'rates', 'is_active',
        'order_id', 'address', 'amount', 'rate', 'fee_type', 'status',
        'tx_hash', 'completed_at', 'error_message',
    ];

    protected $casts = [
        'addresses' => 'array',
        'rates' => 'array',
        'is_active' => 'boolean',
    ];

    public static function getActive(): ?self
    {
        return self::where('is_active', true)->latest()->first();
    }

    public function calculateShares(float $totalFee): array
    {
        $shares = [];
        $distributed = 0;
        $addresses = $this->addresses;
        $rates = $this->rates;

        for ($i = 0; $i < count($addresses); $i++) {
            if ($i === count($addresses) - 1) {
                $amount = bcsub($totalFee, $distributed, 6);
            } else {
                $amount = bcmul($totalFee, bcdiv($rates[$i], 1000, 6), 6);
                $distributed = bcadd($distributed, $amount, 6);
            }
            $shares[] = [
                'address' => $addresses[$i],
                'rate' => $rates[$i],
                'amount' => $amount,
            ];
        }
        return $shares;
    }
}
