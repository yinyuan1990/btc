<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePlatformCompletionTables extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // B端商户保证金充提记录表
        Schema::create('b_merchant_deposits', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('merchant_id')->comment('B端商户ID');
            $table->enum('type', ['deposit', 'withdraw'])->comment('类型：充值/提现');
            $table->decimal('amount', 20, 8)->comment('金额');
            $table->string('address', 255)->nullable()->comment('钱包地址');
            $table->string('tx_hash', 255)->nullable()->comment('交易哈希');
            $table->enum('status', ['pending', 'processing', 'completed', 'rejected'])->default('pending')->comment('状态');
            $table->decimal('fee', 20, 8)->default(0)->comment('手续费');
            $table->text('remark')->nullable()->comment('备注');
            $table->timestamp('completed_at')->nullable()->comment('完成时间');
            $table->timestamps();
            
            $table->index('merchant_id', 'idx_merchant_id');
            $table->index('status', 'idx_status');
            $table->index('created_at', 'idx_created_at');
        });

        // 保证金锁定记录表
        Schema::create('b_merchant_deposit_locks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('merchant_id')->comment('B端商户ID');
            $table->bigInteger('order_id')->comment('订单ID');
            $table->decimal('amount', 20, 8)->comment('锁定金额');
            $table->enum('status', ['locked', 'released'])->default('locked')->comment('状态');
            $table->timestamp('released_at')->nullable()->comment('释放时间');
            $table->timestamps();
            
            $table->index('merchant_id', 'idx_merchant_id');
            $table->index('order_id', 'idx_order_id');
            $table->index('status', 'idx_status');
        });

        // 回调通知日志表
        Schema::create('callback_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('merchant_id')->comment('B端商户ID');
            $table->bigInteger('order_id')->nullable()->comment('订单ID');
            $table->string('event', 100)->comment('事件类型');
            $table->string('callback_url', 500)->comment('回调地址');
            $table->text('request_data')->nullable()->comment('请求数据');
            $table->text('response_data')->nullable()->comment('响应数据');
            $table->enum('status', ['success', 'failed', 'pending'])->default('pending')->comment('状态');
            $table->integer('retry_count')->default(0)->comment('重试次数');
            $table->timestamp('next_retry_at')->nullable()->comment('下次重试时间');
            $table->timestamp('completed_at')->nullable()->comment('完成时间');
            $table->timestamps();
            
            $table->index('merchant_id', 'idx_merchant_id');
            $table->index('status', 'idx_status');
            $table->index('next_retry_at', 'idx_next_retry_at');
        });

        // 智能合约交易记录表
        Schema::create('smart_contract_transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('order_id')->comment('订单ID');
            $table->string('tx_hash', 255)->comment('交易哈希');
            $table->enum('action', ['escrow', 'release', 'refund'])->comment('操作类型');
            $table->string('from_address', 255)->comment('发送地址');
            $table->string('to_address', 255)->comment('接收地址');
            $table->decimal('amount', 20, 8)->comment('USDT金额');
            $table->bigInteger('gas_used')->nullable()->comment('消耗Gas');
            $table->bigInteger('gas_price')->nullable()->comment('Gas价格(Wei)');
            $table->enum('status', ['pending', 'confirmed', 'failed'])->default('pending')->comment('状态');
            $table->integer('confirmation_count')->default(0)->comment('确认数');
            $table->text('error_message')->nullable()->comment('错误信息');
            $table->timestamp('confirmed_at')->nullable()->comment('确认时间');
            $table->timestamps();
            
            $table->unique('tx_hash', 'uk_tx_hash');
            $table->index('order_id', 'idx_order_id');
            $table->index('status', 'idx_status');
        });

        // 修改b_merchants表，添加保证金相关字段
        if (Schema::hasTable('b_merchants')) {
            Schema::table('b_merchants', function (Blueprint $table) {
                if (!Schema::hasColumn('b_merchants', 'deposit_balance')) {
                    $table->decimal('deposit_balance', 20, 8)->default(0)->comment('保证金余额')->after('status');
                }
                if (!Schema::hasColumn('b_merchants', 'frozen_balance')) {
                    $table->decimal('frozen_balance', 20, 8)->default(0)->comment('冻结余额')->after('deposit_balance');
                }
                if (!Schema::hasColumn('b_merchants', 'daily_limit')) {
                    $table->decimal('daily_limit', 20, 8)->nullable()->comment('每日交易限额')->after('frozen_balance');
                }
                if (!Schema::hasColumn('b_merchants', 'single_limit')) {
                    $table->decimal('single_limit', 20, 8)->nullable()->comment('单笔交易限额')->after('daily_limit');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('smart_contract_transactions');
        Schema::dropIfExists('callback_logs');
        Schema::dropIfExists('b_merchant_deposit_locks');
        Schema::dropIfExists('b_merchant_deposits');

        // 删除b_merchants表的新增字段
        if (Schema::hasTable('b_merchants')) {
            Schema::table('b_merchants', function (Blueprint $table) {
                if (Schema::hasColumn('b_merchants', 'single_limit')) {
                    $table->dropColumn('single_limit');
                }
                if (Schema::hasColumn('b_merchants', 'daily_limit')) {
                    $table->dropColumn('daily_limit');
                }
                if (Schema::hasColumn('b_merchants', 'frozen_balance')) {
                    $table->dropColumn('frozen_balance');
                }
                if (Schema::hasColumn('b_merchants', 'deposit_balance')) {
                    $table->dropColumn('deposit_balance');
                }
            });
        }
    }
}
