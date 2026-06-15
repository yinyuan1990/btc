<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\MerchantListing;
use App\Services\ConfigService;

/**
 * 检查承兑商保证金，自动下架广告
 */
class CheckMerchantDeposit extends Command
{
    protected $signature = 'merchant:check-deposit';
    protected $description = '检查承兑商保证金，自动下架保证金不足的广告';

    protected ConfigService $configService;

    public function __construct(ConfigService $configService)
    {
        parent::__construct();
        $this->configService = $configService;
    }

    public function handle()
    {
        $config = $this->configService->getDepositConfig();

        // 如果未开启自动下架，直接返回
        if (!$config['auto_offline']) {
            $this->info('保证金不足自动下架功能未开启');
            return 0;
        }

        $minFreeze = (string)$config['min_freeze'];
        $offlineCount = 0;

        // 查找所有活跃的承兑商
        $merchants = OtcMerchant::where('status', OtcMerchant::STATUS_ACTIVE)->get();

        foreach ($merchants as $merchant) {
            // 检查保证金是否低于最低冻结金额
            if (bccomp($merchant->deposit_amount, $minFreeze, 6) < 0) {
                // 下架所有活跃的挂单
                $affected = MerchantListing::where('merchant_id', $merchant->id)
                    ->where('status', MerchantListing::STATUS_ACTIVE)
                    ->update([
                        'status' => MerchantListing::STATUS_INACTIVE,
                        'updated_at' => now(),
                    ]);

                if ($affected > 0) {
                    $offlineCount += $affected;
                    
                    $this->info("承兑商 #{$merchant->id} 保证金不足（{$merchant->deposit_amount} < {$minFreeze}），已下架 {$affected} 个广告");
                    
                    // 记录日志
                    \Log::info("Auto offline merchant listings due to insufficient deposit", [
                        'merchant_id' => $merchant->id,
                        'deposit_amount' => $merchant->deposit_amount,
                        'min_freeze' => $minFreeze,
                        'offline_count' => $affected,
                    ]);
                }
            }
        }

        $this->info("检查完成，共下架 {$offlineCount} 个广告");
        return 0;
    }
}
