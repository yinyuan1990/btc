<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateProfitSharesTable extends Migration
{
    public function up()
    {
        Schema::create('profit_shares', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->json('addresses')->comment('分润地址列表');
            $table->json('rates')->comment('分润比例列表(千分制)');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('profit_share_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('total_fee', 18, 6)->comment('总手续费');
            $table->json('share_details')->comment('分润明细');
            $table->string('tx_hash', 66)->nullable();
            $table->tinyInteger('status')->default(0)->comment('0待执行 1成功 2失败');
            $table->timestamps();
            $table->index('order_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('profit_share_logs');
        Schema::dropIfExists('profit_shares');
    }
}
