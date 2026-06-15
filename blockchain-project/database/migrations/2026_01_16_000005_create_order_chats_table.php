<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOrderChatsTable extends Migration
{
    public function up()
    {
        Schema::create('order_chats', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_id')->comment('订单ID');
            $table->unsignedBigInteger('sender_id')->comment('发送者ID');
            $table->tinyInteger('sender_type')->comment('1会员 2承兑商 3客服');
            $table->tinyInteger('msg_type')->default(1)->comment('1文本 2图片 3视频');
            $table->text('content')->nullable()->comment('消息内容');
            $table->string('file_url')->nullable()->comment('文件URL');
            $table->boolean('is_read')->default(false);
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('order_chats');
    }
}
