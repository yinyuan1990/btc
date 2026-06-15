<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class CleanupOldCustomerServiceMessages extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'customer-service:cleanup-messages {--days= : 保留天数，不传则从后台配置读取}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清理超过指定天数的客服聊天记录（从后台配置读取，默认90天）';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $configDays = app(\App\Services\ConfigService::class)->getCustomerServiceConfig()['chat_retention_days'] ?? 90;
        $days = (int) ($this->option('days') ?: $configDays);

        if ($days <= 0) {
            $this->info('聊天记录保留天数设为0，跳过清理');
            return 0;
        }

        $cutoffDate = Carbon::now()->subDays($days);

        $this->info("开始清理 {$days} 天前的客服聊天记录（配置值: {$configDays} 天）...");
        $this->info("截止日期: {$cutoffDate->toDateTimeString()}");

        try {
            // 统计要删除的记录数
            $count = DB::table('customer_service_messages')
                ->where('created_at', '<', $cutoffDate)
                ->count();

            if ($count === 0) {
                $this->info('没有需要清理的记录');
                return 0;
            }

            $this->info("找到 {$count} 条需要清理的记录");

            // 删除旧记录
            $deleted = DB::table('customer_service_messages')
                ->where('created_at', '<', $cutoffDate)
                ->delete();

            $this->info("成功清理 {$deleted} 条客服聊天记录");

            // 记录日志
            \Log::info("客服聊天记录清理完成", [
                'days' => $days,
                'cutoff_date' => $cutoffDate->toDateTimeString(),
                'deleted_count' => $deleted,
            ]);

            return 0;
        } catch (\Exception $e) {
            $this->error("清理失败: " . $e->getMessage());
            \Log::error("客服聊天记录清理失败", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return 1;
        }
    }
}
