<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\RateService;

/**
 * 更新USDT-CNY汇率
 */
class UpdateRate extends Command
{
    protected $signature = 'rate:update';
    protected $description = '更新USDT-CNY汇率';

    protected RateService $rateService;

    public function __construct(RateService $rateService)
    {
        parent::__construct();
        $this->rateService = $rateService;
    }

    public function handle()
    {
        $this->info('开始更新汇率...');

        try {
            $result = $this->rateService->forceUpdate();

            $this->info('汇率更新成功:');
            $this->line("  基础汇率: {$result['base_rate']}");
            $this->line("  上浮比例: {$result['markup_percent']}%");
            $this->line("  最终汇率: {$result['final_rate']}");
            $this->line("  数据来源: {$result['source']}");
            $this->line("  更新时间: {$result['updated_at']}");

            return 0;
        } catch (\Exception $e) {
            $this->error('汇率更新失败: ' . $e->getMessage());
            return 1;
        }
    }
}
