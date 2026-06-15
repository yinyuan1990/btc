<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCustomerServiceTicketsTable extends Migration
{
    public function up()
    {
        Schema::create('customer_service_tickets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('ticket_no', 32)->unique()->comment('工单编号');
            $table->unsignedBigInteger('user_id');
            $table->string('issue_type', 20)->comment('order=订单问题 account=账户问题 payment=支付问题 other=其他');
            $table->unsignedBigInteger('order_id')->nullable()->comment('关联订单ID');
            $table->string('title', 200)->comment('工单标题');
            $table->text('content')->comment('问题描述');
            $table->text('images')->nullable()->comment('图片URLs，JSON数组');
            $table->tinyInteger('status')->default(0)->comment('0=待处理 1=处理中 2=已完成 3=已关闭');
            $table->unsignedBigInteger('admin_id')->nullable()->comment('处理管理员ID');
            $table->text('reply')->nullable()->comment('管理员回复');
            $table->timestamp('replied_at')->nullable();
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('customer_service_tickets');
    }
}
