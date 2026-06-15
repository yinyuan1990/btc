<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUsdtWithdrawalsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('usdt_withdrawals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->comment('用户ID');
            $table->string('to_address', 100)->comment('提币地址');
            $table->decimal('amount', 20, 6)->comment('提币金额');
            $table->decimal('gas_fee', 20, 6)->default(0)->comment('Gas费');
            $table->decimal('actual_amount', 20, 6)->comment('实际到账金额');
            $table->tinyInteger('status')->default(0)->comment('状态：0待审核 1审核通过 2处理中 3已完成 4已拒绝');
            $table->string('txid', 100)->nullable()->comment('交易哈希');
            $table->text('reject_reason')->nullable()->comment('拒绝原因');
            $table->unsignedBigInteger('admin_id')->nullable()->comment('审核管理员ID');
            $table->timestamp('reviewed_at')->nullable()->comment('审核时间');
            $table->timestamp('completed_at')->nullable()->comment('完成时间');
            $table->timestamps();

            $table->index('user_id');
            $table->index('status');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('usdt_withdrawals');
    }
}
