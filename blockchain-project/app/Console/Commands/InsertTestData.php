<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InsertTestData extends Command
{
    protected $signature = 'test:insert-merchant-listings';
    protected $description = '插入测试商户挂单数据';

    public function handle()
    {
        try {
            DB::beginTransaction();

            // 1. 创建测试用户
            $userId = DB::table('users')->insertGetId([
                'username' => 'test_merchant_' . time(),
                'phone' => '13800138' . rand(100, 999),
                'password' => bcrypt('123456'),
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->info("✓ 创建测试用户 ID: {$userId}");

            // 2. 创建OTC商户
            $merchantId = DB::table('otc_merchants')->insertGetId([
                'user_id' => $userId,
                'wallet_address' => '0x' . bin2hex(random_bytes(20)), // 生成随机钱包地址
                'status' => 1,
                'global_switch_status' => 1,
                'total_trade_count' => 100,
                'total_trade_amount' => '1000000.00',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->info("✓ 创建OTC商户 ID: {$merchantId}");

            // 3. 创建商户挂单（卖出USDT = 会员买入）
            $listingId1 = DB::table('merchant_listings')->insertGetId([
                'merchant_id' => $merchantId,
                'type' => 2, // 2=卖出USDT（会员买入）
                'price' => '7.20',
                'min_amount' => '100.00',
                'max_amount' => '50000.00',
                'available_amount' => '10000.000000',
                'traded_amount' => '0.000000',
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->info("✓ 创建卖出挂单 ID: {$listingId1} (价格: 7.20 CNY/USDT)");

            // 4. 创建商户挂单（买入USDT = 会员卖出）
            $listingId2 = DB::table('merchant_listings')->insertGetId([
                'merchant_id' => $merchantId,
                'type' => 1, // 1=买入USDT（会员卖出）
                'price' => '7.10',
                'min_amount' => '100.00',
                'max_amount' => '50000.00',
                'available_amount' => '10000.000000',
                'traded_amount' => '0.000000',
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->info("✓ 创建买入挂单 ID: {$listingId2} (价格: 7.10 CNY/USDT)");

            DB::commit();

            $this->info("\n========================================");
            $this->info("测试数据创建成功！");
            $this->info("========================================");
            $this->info("用户名: test_merchant_" . (time()));
            $this->info("密码: 123456");
            $this->info("商户ID: {$merchantId}");
            $this->info("挂单数量: 2条");
            $this->info("- 卖出挂单(会员买入): 7.20 CNY/USDT, 可用10000 USDT");
            $this->info("- 买入挂单(会员卖出): 7.10 CNY/USDT, 可用10000 USDT");
            $this->info("\n现在可以在前端测试交易了！");

            return 0;
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error("创建失败: " . $e->getMessage());
            return 1;
        }
    }
}
