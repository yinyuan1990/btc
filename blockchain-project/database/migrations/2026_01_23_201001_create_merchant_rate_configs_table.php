<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMerchantRateConfigsTable extends Migration
{
    public function up()
    {
        Schema::create('merchant_rate_configs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->comment('承兑商ID');
            $table->string('payment_method', 20)->nullable()->comment('付款方式:alipay,bank,wechat');
            $table->decimal('buy_rate', 10, 4)->nullable()->comment('买入汇率(专属)');
            $table->decimal('sell_rate', 10, 4)->nullable()->comment('卖出汇率(专属)');
            $table->tinyInteger('status')->default(1)->comment('状态:0=禁用,1=启用');
            $table->timestamps();
            
            $table->index(['merchant_id', 'payment_method']);
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('merchant_rate_configs');
    }
}
