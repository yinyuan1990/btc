<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateOrderProofsTable extends Migration
{
    public function up()
    {
        Schema::create('order_proofs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_id')->comment('订单ID');
            $table->unsignedBigInteger('uploader_id')->comment('上传者ID');
            $table->tinyInteger('uploader_type')->comment('1会员 2承兑商');
            $table->tinyInteger('proof_type')->comment('1付款凭证 2收款凭证');
            $table->string('file_url')->comment('文件URL');
            $table->string('file_type', 16)->comment('image/video');
            $table->tinyInteger('status')->default(0)->comment('0待审核 1通过 2驳回');
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->text('review_remark')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index('order_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('order_proofs');
    }
}
