<?php

namespace App\Console\Commands;

use App\Services\Escrow\RiskControlService;
use Illuminate\Console\Command;

class CheckRiskControl extends Command
{
    protected $signature = 'risk:check';
    protected $description = '检查用户和承兑商风控，自动封禁异常行为';

    public function handle(RiskControlService $riskService)
    {
        $this->info('开始风控检查...');
        
        try {
            $riskService->batchCheck();
            $this->info('风控检查完成');
        } catch (\Exception $e) {
            $this->error('风控检查失败: ' . $e->getMessage());
            \Log::error('风控检查失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return 1;
        }
        
        return 0;
    }
}
