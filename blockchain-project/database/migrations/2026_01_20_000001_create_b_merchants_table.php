<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBMerchantsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('b_merchants', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('merchant_no', 32)->unique()->comment('商户单号 MER+时间戳+随机数');
            $table->string('name', 100)->comment('商户名称');
            $table->string('email', 100);
            $table->string('phone', 20);
            $table->string('website', 255)->nullable();
            $table->string('whatsapp', 50)->nullable();
            $table->string('telegram', 50)->nullable();
            $table->decimal('buy_fee_rate', 5, 2)->default(0.00)->comment('购买费率%');
            $table->decimal('sell_fee_rate', 5, 2)->default(0.00)->comment('出售费率%');
            $table->tinyInteger('status')->default(1)->comment('1=启用 0=关闭');
            $table->timestamps();
            
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('b_merchants');
    }
}
