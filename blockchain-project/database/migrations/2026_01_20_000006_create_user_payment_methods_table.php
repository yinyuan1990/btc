<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserPaymentMethodsTable extends Migration
{
    public function up()
    {
        Schema::create('user_payment_methods', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('type', 20)->comment('bank=银行卡 alipay=支付宝 wechat=微信');
            $table->string('account_name', 100)->comment('账户名(实名)');
            $table->string('account_number', 100)->comment('账号');
            $table->string('bank_name', 100)->nullable()->comment('银行名称(仅银行卡)');
            $table->string('qr_code_url', 255)->nullable()->comment('二维码URL');
            $table->tinyInteger('is_enabled')->default(1)->comment('是否启用');
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('type');
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_payment_methods');
    }
}
