<?php

namespace App\Console\Commands;

use App\Services\MerchantBalanceService;
use Illuminate\Console\Command;

/**
 * 定时同步承兑商余额
 */
class SyncMerchantBalances extends Command
{
    protected $signature = 'merchant:sync-balances';
    protected $description = '同步所有承兑商的合约余额';

    private $balanceService;

    public function __construct(MerchantBalanceService $balanceService)
    {
        parent::__construct();
        $this->balanceService = $balanceService;
    }

    public function handle()
    {
        $this->info('开始同步承兑商余额...');

        $successCount = $this->balanceService->syncAllMerchants();

        $this->info("同步完成！成功: {$successCount}");

        return 0;
    }
}
