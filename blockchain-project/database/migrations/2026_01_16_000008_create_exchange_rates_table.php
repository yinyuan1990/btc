<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateExchangeRatesTable extends Migration
{
    public function up()
    {
        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('source', 32)->default('okx')->comment('数据源');
            $table->string('pair', 16)->default('USDT/CNY');
            $table->decimal('base_rate', 18, 6)->comment('基础汇率');
            $table->decimal('float_rate', 8, 6)->default(0.0005)->comment('上浮比例');
            $table->decimal('final_rate', 18, 6)->comment('最终汇率');
            $table->timestamps();
            $table->index(['source', 'pair']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('exchange_rates');
    }
}
