<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WithdrawalConfig extends Model
{
    protected $fillable = [
        'type',
        'min_amount',
        'daily_limit',
        'fee_rules',
        'gas_fee_min',
        'gas_fee_max',
        'enabled',
        'notice',
    ];

    protected $casts = [
        'min_amount' => 'decimal:8',
        'daily_limit' => 'decimal:8',
        'fee_rules' => 'array',
        'gas_fee_min' => 'decimal:8',
        'gas_fee_max' => 'decimal:8',
        'enabled' => 'boolean',
    ];

    // 类型常量
    const TYPE_USDT = 'usdt';
    const TYPE_CNY = 'cny';

    // 计算手续费
    public function calculateFee($amount)
    {
        if (!$this->fee_rules || !is_array($this->fee_rules)) {
            return 0;
        }

        foreach ($this->fee_rules as $rule) {
            $min = $rule['min'] ?? 0;
            $max = $rule['max'] ?? PHP_FLOAT_MAX;
            
            if ($amount >= $min && $amount < $max) {
                if ($rule['type'] === 'fixed') {
                    return $rule['value'];
                } elseif ($rule['type'] === 'percent') {
                    return $amount * ($rule['value'] / 100);
                }
            }
        }

        return 0;
    }

    // 获取 Gas 费预估
    public function getEstimatedGasFee()
    {
        if ($this->type !== self::TYPE_USDT) {
            return 0;
        }

        return ($this->gas_fee_min + $this->gas_fee_max) / 2;
    }
}
