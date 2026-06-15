<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMerchantWithdrawsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('merchant_withdraws', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->comment('承兑商ID');
            $table->decimal('amount', 20, 6)->comment('提现金额');
            $table->string('wallet_address', 100)->comment('提现钱包地址');
            $table->string('tx_hash', 100)->nullable()->comment('交易哈希');
            $table->enum('status', ['pending', 'processing', 'completed', 'failed'])->default('pending')->comment('状态');
            $table->timestamp('processed_at')->nullable()->comment('处理时间');
            $table->timestamp('completed_at')->nullable()->comment('完成时间');
            $table->text('remark')->nullable()->comment('备注');
            $table->timestamps();

            $table->index('merchant_id');
            $table->index('status');
            $table->index('tx_hash');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('merchant_withdraws');
    }
}
