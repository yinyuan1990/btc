<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOtcMerchantsTable extends Migration
{
    public function up()
    {
        Schema::create('otc_merchants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->comment('关联用户ID');
            $table->string('wallet_address', 64)->comment('BSC钱包地址');
            $table->decimal('deposit_amount', 18, 6)->default(0)->comment('保证金金额');
            $table->timestamp('deposit_time')->nullable()->comment('保证金缴纳时间');
            $table->timestamp('withdraw_request_time')->nullable()->comment('退还申请时间');
            $table->tinyInteger('status')->default(0)->comment('0待审核1正常2冻结3注销中');
            $table->tinyInteger('kyc_status')->default(0)->comment('0未认证1已认证');
            $table->string('real_name', 64)->nullable();
            $table->string('id_card', 32)->nullable();
            $table->decimal('total_trade_amount', 18, 2)->default(0);
            $table->integer('total_trade_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique('user_id');
            $table->unique('wallet_address');
        });
    }

    public function down()
    {
        Schema::dropIfExists('otc_merchants');
    }
}
