<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgentsTable extends Migration
{
    public function up()
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->unique()->comment('用户ID');
            $table->unsignedBigInteger('parent_id')->nullable()->comment('上级代理ID');
            $table->tinyInteger('level')->default(1)->comment('代理等级');
            $table->decimal('commission_rate', 5, 2)->default(0.00)->comment('佣金比例%');
            $table->decimal('total_commission', 20, 6)->default(0)->comment('累计佣金');
            $table->decimal('available_commission', 20, 6)->default(0)->comment('可提现佣金');
            $table->integer('total_referrals')->default(0)->comment('下级总数');
            $table->tinyInteger('status')->default(1)->comment('1=正常 0=禁用');
            $table->timestamps();
            
            $table->index('parent_id');
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('agents');
    }
}
