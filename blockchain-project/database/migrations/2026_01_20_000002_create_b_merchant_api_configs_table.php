<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateBMerchantApiConfigsTable extends Migration
{
    public function up()
    {
        Schema::create('b_merchant_api_configs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->unique();
            $table->string('api_key', 64)->comment('API密钥');
            $table->string('api_secret', 64)->comment('API密钥(加密存储)');
            $table->text('ip_whitelist')->nullable()->comment('IP白名单，JSON数组');
            $table->integer('rate_limit')->default(100)->comment('每分钟调用次数限制');
            $table->string('signature_method', 20)->default('SHA256')->comment('签名方法');
            $table->timestamps();
            
            $table->index('api_key');
        });
    }

    public function down()
    {
        Schema::dropIfExists('b_merchant_api_configs');
    }
}
