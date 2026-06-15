<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Support\Facades\Log;

class BatchSettleFees extends Command
{
    protected $signature = 'contract:settle-fees';
    protected $description = '批量结算链上累积手续费（每日一次，分发给四方分润地址）';

    public function handle()
    {
        $this->info('开始批量结算手续费...');

        try {
            $bc = BlockchainServiceFactory::create();

            $pending = $bc->getPendingFees();
            $pendingUsdt = bcdiv($pending, '1000000', 6);
            $this->info("待结算手续费: {$pendingUsdt} USDT");

            if (bccomp($pending, '0', 0) <= 0) {
                $this->info('没有待结算的手续费，跳过。');
                Log::info('BatchSettleFees: no pending fees');
                return 0;
            }

            $result = $bc->batchSettleFees();

            if ($result['success']) {
                $this->info("结算成功! TxHash: {$result['txHash']}");
                Log::info('BatchSettleFees success', [
                    'pending_fees' => $pendingUsdt,
                    'tx_hash' => $result['txHash'],
                ]);
            } else {
                $this->error("结算失败: {$result['error']}");
                Log::error('BatchSettleFees failed', ['error' => $result['error']]);
                return 1;
            }
        } catch (\Exception $e) {
            $this->error("异常: {$e->getMessage()}");
            Log::error('BatchSettleFees exception', ['error' => $e->getMessage()]);
            return 1;
        }

        return 0;
    }
}
