<?php
/*
 * @Descripttion:
 * @version:
 * @Author: GuaPi
 * @Date: 2021-07-29 10:40:49
 * @LastEditors: GuaPi
 * @LastEditTime: 2021-08-14 10:05:14
 */

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
        /**
         * The Artisan commands provided by your application.
         *
         * @var array
         */
        protected $commands = [
                \App\Console\Commands\CreateOptionScene::class,
                \App\Console\Commands\CheckUserAuth::class,
                \App\Console\Commands\CancelScene::class,
                \App\Console\Commands\UpdateExchangeRate::class,
                \App\Console\Commands\DealRobot::class,
                \App\Console\Commands\ContractDealRobot::class,
                \App\Console\Commands\collection::class,
                \App\Console\Commands\FlatPosition::class,

                \App\Console\Commands\FakeKline::class,
                \App\Console\Commands\HandleTimeoutOrders::class,
                \App\Console\Commands\PruneOrderChats::class,
                \App\Console\Commands\CleanupOldCustomerServiceMessages::class,
                
                // 订单池撮合相关
                \App\Console\Commands\SyncOrderStatus::class,
                \App\Console\Commands\HandleOrderTimeout::class,
                
                // 承兑商保证金检查
                \App\Console\Commands\CheckMerchantDeposit::class,
                
                // 汇率更新
                \App\Console\Commands\UpdateRate::class,
                
                // 分润执行
                \App\Console\Commands\ExecuteProfitShares::class,
                
                // 风控检查
                \App\Console\Commands\CheckRiskControl::class,
                
                // B端API相关命令
                \App\Console\Commands\ProcessExpiredOrders::class,
                
                // 外汇平台私钥同步
                \App\Console\Commands\SyncForexKeys::class,
        ];

        /**
         * Define the application's command schedule.
         *
         * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
         * @return void
         */
        protected function schedule(Schedule $schedule)
        {
                // $schedule->command('inspire')
                //          ->hourly();

                //创建期权场景 每分钟
                $schedule->command('createOptionScene')->everyMinute()->withoutOverlapping()->runInBackground();
                //用户认证系统自动审核通过
                //$schedule->command('checkUserAuth')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
                // 异常期权场景处理
                $schedule->command('cancelScene')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
                // Exchange委托取消
                $schedule->command('cancelBuyEntrust')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
                $schedule->command('cancelSellEntrust')->everyFiveMinutes()->withoutOverlapping()->runInBackground();

                // 更新USD-CNY汇率
                $schedule->command('updateExchangeRate')->hourly()->withoutOverlapping()->runInBackground();
                // LVOK线
                $schedule->command('fakeKline')->dailyAt('23:00')->withoutOverlapping()->runInBackground();
                $schedule->command('fakeKline1')->dailyAt('23:00')->withoutOverlapping()->runInBackground();
                $schedule->command('fakeKline2')->dailyAt('23:00')->withoutOverlapping()->runInBackground();
                // 归集任务
                //        $schedule->command('collection')->everyMinute()->withoutOverlapping()->runInBackground();

                // erc20usdt充值扫描
                //        $schedule->command('ethtokentx')->everyTenMinutes()->withoutOverlapping()->runInBackground();
                // trc20usdt充值扫描
                //        $schedule->command('trxtokentx')->everyTenMinutes()->withoutOverlapping()->runInBackground();

                // 资金费收取
                // $schedule->command('capitalCost')->dailyAt('00:00')->withoutOverlapping()->runInBackground();
                // $schedule->command('capitalCost')->dailyAt('08:00')->withoutOverlapping()->runInBackground();
                // $schedule->command('capitalCost')->dailyAt('16:00')->withoutOverlapping()->runInBackground();

                // 申购活动
                $schedule->command('subscribe:settlement')->hourly()->withoutOverlapping()->runInBackground();

                // 期权每日返佣结算
                $schedule->command('Contract:SettleReward')->dailyAt('12:00')->withoutOverlapping()->runInBackground();
                // 代理业绩统计(按周)
                // $schedule->command('performance:statistics')->hourly()->withoutOverlapping()->runInBackground();

                // $schedule->command('check-otc-entrust')->everyMinute()->withoutOverlapping()->runInBackground();
                // $schedule->command('check-otc-order')->everyMinute()->withoutOverlapping()->runInBackground();
                // $schedule->command('auto-confirm-otc-order')->everyMinute()->withoutOverlapping()->runInBackground();
                
                // 托管订单超时处理（每分钟）
                $schedule->command('escrow:handle-timeout')->everyMinute()->withoutOverlapping()->runInBackground();
                
                // 承兑商保证金检查（每5分钟）
                $schedule->command('merchant:check-deposit')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
                
                // 汇率更新（每小时）
                $schedule->command('rate:update')->hourly()->withoutOverlapping()->runInBackground();
                
                // OKX汇率更新（每分钟）
                $schedule->command('escrow:update-rate')->everyMinute()->withoutOverlapping()->runInBackground();
                
                // 分润执行（每10分钟）
                $schedule->command('profit:execute')->everyTenMinutes()->withoutOverlapping()->runInBackground();
                
                // 订单池撮合 - 订单状态同步（每分钟）
                $schedule->command('order:sync-status')->everyMinute()->withoutOverlapping()->runInBackground();
                
                // 订单池撮合 - 超时处理（每5分钟，超时30分钟）
                $schedule->command('order:handle-timeout --minutes=30')->everyFiveMinutes()->withoutOverlapping()->runInBackground();
                
                // 聊天记录归档（每天凌晨2点执行）
                $schedule->command('escrow:prune-chats')->dailyAt('02:00')->withoutOverlapping()->runInBackground();
                
                // 客服聊天记录清理（每天凌晨3点执行，保留天数从配置读取）
                $schedule->command('customer-service:cleanup-messages')->dailyAt('03:00')->withoutOverlapping()->runInBackground();
                
                // 风控检查（每6小时执行一次）
                $schedule->command('risk:check')->cron('0 */6 * * *')->withoutOverlapping()->runInBackground();
                
                // ==================== B端API定时任务 ====================
                // B端订单超时处理（每分钟检查一次）
                $schedule->command('orders:process-expired')->everyMinute()->withoutOverlapping()->runInBackground();
                
                // B端回调重试（每5分钟执行一次）
                $schedule->call(function () {
                    app(\App\Services\CallbackService::class)->retryFailedCallbacks();
                })->everyFiveMinutes()->name('b-merchant-callback-retry');
                
                // ==================== 链上手续费每日批量结算 ====================
                $schedule->command('contract:settle-fees')->dailyAt('00:05')->withoutOverlapping()->runInBackground();
                
                // ==================== 外汇平台私钥同步到Java（每日0点） ====================
                $schedule->command('forex:sync-keys')->dailyAt('00:00')->withoutOverlapping()->runInBackground();
        }

        /**
         * Register the commands for the application.
         *
         * @return void
         */
        protected function commands()
        {
                $this->load(__DIR__ . '/Commands');

                require base_path('routes/console.php');
        }
}
