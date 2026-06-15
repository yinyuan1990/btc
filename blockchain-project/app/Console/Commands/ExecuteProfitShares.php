<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\ProfitShareService;

/**
 * 执行待处理的分润
 */
class ExecuteProfitShares extends Command
{
    protected $signature = 'profit:execute {--limit=100 : 每次处理数量}';
    protected $description = '执行待处理的分润转账';

    protected ProfitShareService $profitShareService;

    public function __construct(ProfitShareService $profitShareService)
    {
        parent::__construct();
        $this->profitShareService = $profitShareService;
    }

    public function handle()
    {
        $limit = (int)$this->option('limit');

        $this->info("开始执行分润，每次处理 {$limit} 条...");

        try {
            $count = $this->profitShareService->executePendingShares($limit);

            $this->info("分润执行完成，成功处理 {$count} 条");

            return 0;
        } catch (\Exception $e) {
            $this->error('分润执行失败: ' . $e->getMessage());
            return 1;
        }
    }
}
