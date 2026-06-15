<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateForexWithdrawals extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('forex_platforms', 'withdraw_fee')) {
            Schema::table('forex_platforms', function (Blueprint $table) {
                $table->decimal('withdraw_fee', 16, 6)->default(1.000000)->after('sell_fee_rate')->comment('提现手续费(USDT)');
            });
        }

        if (!Schema::hasTable('forex_withdrawals')) {
            Schema::create('forex_withdrawals', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('platform_id')->index();
                $table->decimal('amount', 20, 6)->comment('申请金额');
                $table->decimal('fee', 16, 6)->comment('手续费');
                $table->decimal('actual_amount', 20, 6)->comment('实际到账');
                $table->string('to_address', 64)->comment('提现地址');
                $table->tinyInteger('status')->default(0)->comment('0=待审核 1=已通过 2=已驳回 3=转账中 4=已完成 5=转账失败');
                $table->string('tx_hash', 128)->nullable();
                $table->string('admin_remark', 255)->nullable()->comment('审核备注');
                $table->unsignedBigInteger('reviewed_by')->nullable()->comment('审核管理员ID');
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('forex_withdrawals');
        if (Schema::hasColumn('forex_platforms', 'withdraw_fee')) {
            Schema::table('forex_platforms', function (Blueprint $table) {
                $table->dropColumn('withdraw_fee');
            });
        }
    }
}
