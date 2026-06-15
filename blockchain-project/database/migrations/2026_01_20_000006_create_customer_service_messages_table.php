<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCustomerServiceMessagesTable extends Migration
{
    public function up()
    {
        Schema::create('customer_service_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->comment('用户ID');
            $table->unsignedBigInteger('order_id')->nullable()->comment('关联订单ID');
            $table->unsignedBigInteger('sender_id')->comment('发送者ID');
            $table->tinyInteger('sender_type')->default(1)->comment('发送者类型：1=用户 3=客服');
            $table->tinyInteger('msg_type')->default(1)->comment('消息类型：1=文本 2=图片');
            $table->text('content')->comment('消息内容（加密）');
            $table->string('file_url', 500)->nullable()->comment('文件URL（图片/附件）');
            $table->tinyInteger('is_read')->default(0)->comment('是否已读：0=未读 1=已读');
            $table->timestamps();

            $table->index('user_id');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('customer_service_messages');
    }
}
