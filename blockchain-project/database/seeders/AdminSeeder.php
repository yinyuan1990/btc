<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Admin;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        // 创建超级管理员
        Admin::create([
            'username' => config('admin.default_admin.username', 'admin'),
            'password' => Hash::make(config('admin.default_admin.password', '12345678')),
            'role' => 'super_admin',
            'status' => 1,
            'permissions' => null, // 超级管理员拥有所有权限
        ]);

        // 创建运营人员示例
        Admin::create([
            'username' => 'operator',
            'password' => Hash::make('12345678'),
            'role' => 'operator',
            'status' => 1,
            'permissions' => [
                'user.view',
                'user.freeze',
                'user.unfreeze',
                'kyc.approve',
                'kyc.reject',
                'merchant.approve',
                'merchant.reject',
                'order.view',
                'arbitration.view',
                'arbitration.resolve',
                'stats.view',
            ],
        ]);

        // 创建客服人员示例
        Admin::create([
            'username' => 'service',
            'password' => Hash::make('12345678'),
            'role' => 'customer_service',
            'status' => 1,
            'permissions' => [
                'user.view',
                'order.view',
                'arbitration.view',
                'arbitration.resolve',
                'chat.view',
            ],
        ]);
    }
}
