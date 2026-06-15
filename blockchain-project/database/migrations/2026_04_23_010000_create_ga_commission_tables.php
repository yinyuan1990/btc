<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // 总代理佣金累计表
        Schema::create('ga_commission_summary', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id')->comment('总代理承兑商ID');
            $table->unsignedBigInteger('user_id')->comment('总代理用户ID');
            $table->decimal('total_earned', 20, 6)->default(0)->comment('累计产生佣金');
            $table->decimal('total_paid', 20, 6)->default(0)->comment('累计已发放');
            $table->decimal('unpaid', 20, 6)->default(0)->comment('待发放佣金');
            $table->timestamps();
            $table->unique('merchant_id');
            $table->index('user_id');
        });

        // 总代理佣金明细（每笔订单产生的）
        Schema::create('ga_commission_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('merchant_id')->comment('总代理承兑商ID');
            $table->unsignedBigInteger('user_id')->comment('总代理用户ID');
            $table->unsignedBigInteger('order_id')->nullable()->comment('关联订单ID');
            $table->string('order_no', 50)->nullable();
            $table->decimal('amount', 20, 6)->comment('佣金金额');
            $table->string('type', 20)->default('earn')->comment('earn=产生 pay=发放');
            $table->string('remark', 500)->nullable();
            $table->timestamps();
            $table->index(['merchant_id', 'type']);
            $table->index('order_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('ga_commission_logs');
        Schema::dropIfExists('ga_commission_summary');
    }
};
