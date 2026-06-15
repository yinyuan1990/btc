<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMerchantListingsTable extends Migration
{
    public function up()
    {
        Schema::create('merchant_listings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->comment('承兑商ID');
            $table->tinyInteger('type')->comment('1买入USDT 2卖出USDT');
            $table->decimal('price', 18, 4)->comment('单价CNY/USDT');
            $table->decimal('min_amount', 18, 2)->comment('最小交易额CNY');
            $table->decimal('max_amount', 18, 2)->comment('最大交易额CNY');
            $table->decimal('available_amount', 18, 6)->comment('可用数量USDT');
            $table->decimal('traded_amount', 18, 6)->default(0)->comment('已成交数量');
            $table->tinyInteger('status')->default(1)->comment('1上架 0下架');
            $table->timestamps();
            $table->index(['type', 'status', 'price']);
            $table->index('merchant_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('merchant_listings');
    }
}
