<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMerchantOrderSwitchLogsTable extends Migration
{
    public function up()
    {
        Schema::create('merchant_order_switch_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id');
            $table->string('action', 20)->comment('enable=开启 disable=关闭');
            $table->integer('affected_orders')->default(0)->comment('受影响的挂单数量');
            $table->string('ip_address', 50)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();
            
            $table->index('merchant_id');
            $table->index('created_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('merchant_order_switch_logs');
    }
}
