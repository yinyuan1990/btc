<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAgentCommissionsTable extends Migration
{
    public function up()
    {
        Schema::create('agent_commissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('agent_id');
            $table->unsignedBigInteger('order_id')->comment('关联订单ID');
            $table->unsignedBigInteger('referral_user_id')->comment('下级用户ID');
            $table->decimal('amount', 20, 6)->comment('佣金金额');
            $table->decimal('rate', 5, 2)->comment('佣金比例%');
            $table->string('status', 20)->default('pending')->comment('pending=待结算 settled=已结算');
            $table->timestamp('settled_at')->nullable()->comment('结算时间');
            $table->timestamps();
            
            $table->index('agent_id');
            $table->index('order_id');
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('agent_commissions');
    }
}
