<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TestDataSeeder extends Seeder
{
    /**
     * 创建测试数据
     */
    public function run()
    {
        echo "开始创建测试数据...\n\n";

        // 1. 创建管理员
        echo "1. 创建管理员账号...\n";
        DB::table('admins')->insert([
            'username' => 'admin',
            'password' => Hash::make('password'),
            'email' => 'admin@test.com',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        echo "   ✅ 管理员创建成功\n\n";

        // 2. 创建承兑商（需要手动填入钱包地址）
        echo "2. 创建承兑商账号...\n";
        $merchants = [
            [
                'username' => 'merchant1',
                'password' => Hash::make('password'),
                'email' => 'merchant1@test.com',
                'wallet_address' => 'TQMByAZZT3tRsWiqHHP9foZ1BkYFgXSLZJ', // 使用平台钱包地址作为示例
                'status' => 1, // 1=已审核
                'balance' => 10000, // 10000 USDT
            ],
            [
                'username' => 'merchant2',
                'password' => Hash::make('password'),
                'email' => 'merchant2@test.com',
                'wallet_address' => 'TQMByAZZT3tRsWiqHHP9foZ1BkYFgXSLZJ',
                'status' => 1,
                'balance' => 10000,
            ],
            [
                'username' => 'merchant3',
                'password' => Hash::make('password'),
                'email' => 'merchant3@test.com',
                'wallet_address' => 'TQMByAZZT3tRsWiqHHP9foZ1BkYFgXSLZJ',
                'status' => 1,
                'balance' => 10000,
            ],
        ];

        foreach ($merchants as $merchant) {
            DB::table('b_members')->insert(array_merge($merchant, [
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }
        echo "   ✅ 承兑商创建成功（3个）\n\n";

        // 3. 创建普通用户
        echo "3. 创建普通用户账号...\n";
        $users = [
            ['username' => 'user1', 'email' => 'user1@test.com'],
            ['username' => 'user2', 'email' => 'user2@test.com'],
            ['username' => 'user3', 'email' => 'user3@test.com'],
            ['username' => 'user4', 'email' => 'user4@test.com'],
            ['username' => 'user5', 'email' => 'user5@test.com'],
        ];

        foreach ($users as $user) {
            DB::table('users')->insert([
                'username' => $user['username'],
                'password' => Hash::make('password'),
                'email' => $user['email'],
                'status' => 1,
                'usdt_balance' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        echo "   ✅ 用户创建成功（5个）\n\n";

        echo "========================================\n";
        echo "✅ 测试数据创建完成！\n";
        echo "========================================\n\n";
        
        echo "📋 测试账号信息：\n\n";
        
        echo "管理员账号：\n";
        echo "  登录地址：http://127.0.0.1:8000/admin\n";
        echo "  用户名：admin\n";
        echo "  密码：password\n\n";
        
        echo "承兑商账号（B端）：\n";
        echo "  登录地址：http://127.0.0.1:3000/merchant/login\n";
        echo "  merchant1 / password（余额：10,000 USDT）\n";
        echo "  merchant2 / password（余额：10,000 USDT）\n";
        echo "  merchant3 / password（余额：10,000 USDT）\n";
        echo "  ⚠️  钱包地址使用的是平台地址，仅供测试\n\n";
        
        echo "普通用户账号（C端）：\n";
        echo "  登录地址：http://127.0.0.1:3000/login\n";
        echo "  user1 / password\n";
        echo "  user2 / password\n";
        echo "  user3 / password\n";
        echo "  user4 / password\n";
        echo "  user5 / password\n\n";
        
        echo "========================================\n";
        echo "📝 下一步操作：\n";
        echo "========================================\n\n";
        
        echo "1. 承兑商登录后台，创建挂单：\n";
        echo "   - 创建卖单（卖出 USDT）\n";
        echo "   - 创建买单（买入 USDT）\n\n";
        
        echo "2. 用户登录前端，开始交易：\n";
        echo "   - 浏览卖单，购买 USDT\n";
        echo "   - 浏览买单，卖出 USDT\n\n";
        
        echo "3. 订单会自动创建，无需手动创建！\n\n";
        
        echo "========================================\n";
        echo "🎯 测试流程：\n";
        echo "========================================\n\n";
        
        echo "承兑商操作：\n";
        echo "  1. 登录 → 2. 创建挂单 → 3. 等待用户下单 → 4. 确认订单\n\n";
        
        echo "用户操作：\n";
        echo "  1. 登录 → 2. 浏览挂单 → 3. 下单（自动创建订单）→ 4. 付款/收款\n\n";
    }
}
