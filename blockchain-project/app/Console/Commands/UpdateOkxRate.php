<?php

namespace App\Console\Commands;

use App\Services\Escrow\AutoRateService;
use App\Services\Escrow\RateConfigService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class UpdateOkxRate extends Command
{
    protected $signature = 'escrow:update-rate';
    protected $description = '定时更新自动汇率（C2C/P2P 实时报价）';

    public function handle(AutoRateService $autoRateService)
    {
        $setting = $autoRateService->getSetting();

        if (empty($setting['enabled'])) {
            $this->info('自动汇率未开启，跳过更新');
            return 0;
        }

        $platform = $setting['platform'] ?? 'okx';

        try {
            $rate = $autoRateService->fetchAndUpdate($platform);

            if (!$rate) {
                $this->error("汇率拉取失败 [{$platform}]");
                Log::warning('定时自动汇率拉取失败', ['platform' => $platform]);
                return 1;
            }

            Cache::forget(RateConfigService::CACHE_KEY);

            $this->info("汇率更新成功 [{$platform}]: {$rate}");
            return 0;
        } catch (\Exception $e) {
            $this->error("汇率更新异常: {$e->getMessage()}");
            Log::error('定时自动汇率更新异常', ['error' => $e->getMessage()]);
            return 1;
        }
    }
}
