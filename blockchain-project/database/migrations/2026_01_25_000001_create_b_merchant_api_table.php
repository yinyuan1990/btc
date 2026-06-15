<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBMerchantApiTable extends Migration
{
    public function up()
    {
        // B端商户API配置表
        Schema::create('b_merchant_api_configs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->comment('关联b_merchants表');
            $table->string('api_key', 64)->unique()->comment('API密钥');
            $table->string('api_secret', 64)->comment('API密钥（加密存储）');
            $table->text('ip_whitelist')->nullable()->comment('IP白名单（JSON数组）');
            $table->string('notify_url', 500)->nullable()->comment('回调地址');
            $table->boolean('enabled')->default(true)->comment('是否启用');
            $table->timestamp('last_used_at')->nullable()->comment('最后使用时间');
            $table->timestamps();
            
            $table->foreign('merchant_id')->references('id')->on('b_merchants')->onDelete('cascade');
            $table->index('api_key');
        });

        // B端API调用日志表
        Schema::create('b_merchant_api_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->comment('商户ID');
            $table->string('api_key', 64)->comment('API密钥');
            $table->string('endpoint', 200)->comment('接口地址');
            $table->string('method', 10)->comment('请求方法');
            $table->text('request_params')->nullable()->comment('请求参数');
            $table->text('response_data')->nullable()->comment('响应数据');
            $table->integer('response_code')->comment('响应状态码');
            $table->string('ip', 45)->comment('请求IP');
            $table->integer('duration')->comment('耗时（毫秒）');
            $table->timestamps();
            
            $table->index('merchant_id');
            $table->index('created_at');
        });

        // B端订单映射表（关联B端用户ID和订单）
        Schema::create('b_merchant_order_mappings', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->comment('商户ID');
            $table->string('merchant_user_id', 100)->comment('B端平台的用户ID');
            $table->string('merchant_user_name', 100)->comment('B端平台的用户姓名');
            $table->unsignedBigInteger('order_id')->comment('托管订单ID');
            $table->string('order_no', 50)->comment('订单号');
            $table->timestamps();
            
            $table->foreign('merchant_id')->references('id')->on('b_merchants')->onDelete('cascade');
            $table->foreign('order_id')->references('id')->on('escrow_orders')->onDelete('cascade');
            $table->index(['merchant_id', 'merchant_user_id']);
            $table->index('order_no');
        });
    }

    public function down()
    {
        Schema::dropIfExists('b_merchant_order_mappings');
        Schema::dropIfExists('b_merchant_api_logs');
        Schema::dropIfExists('b_merchant_api_configs');
    }
}
