<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\WithdrawalConfig;

class WithdrawalConfigSeeder extends Seeder
{
    public function run()
    {
        // USDT 提币配置
        WithdrawalConfig::updateOrCreate(
            ['type' => 'usdt'],
            [
                'min_amount' => 10,
                'daily_limit' => 10000,
                'gas_fee_min' => 0.5,
                'gas_fee_max' => 1.5,
                'fee_rules' => null,
                'enabled' => true,
                'notice' => '1. 提币地址必须为 BSC 链 USDT 地址；2. 提币将在审核通过后 1-3 个工作日内到账；3. Gas 费由平台承担，将从提币金额中扣除等值 USDT。',
            ]
        );

        // CNY 提现配置
        WithdrawalConfig::updateOrCreate(
            ['type' => 'cny'],
            [
                'min_amount' => 100,
                'daily_limit' => 50000,
                'gas_fee_min' => null,
                'gas_fee_max' => null,
                'fee_rules' => [
                    [
                        'min' => 0,
                        'max' => 1000,
                        'type' => 'fixed',
                        'value' => 1,
                    ],
                    [
                        'min' => 1000,
                        'max' => 10000,
                        'type' => 'percent',
                        'value' => 0.1,
                    ],
                    [
                        'min' => 10000,
                        'max' => PHP_FLOAT_MAX,
                        'type' => 'percent',
                        'value' => 0.05,
                    ],
                ],
                'enabled' => true,
                'notice' => '1. 提现将在审核通过后 1-3 个工作日内到账；2. 请确保收款账户信息正确，否则可能导致打款失败；3. 手续费按阶梯收取：≤1000元收1元，1000-10000元收0.1%，>10000元收0.05%。',
            ]
        );
    }
}
