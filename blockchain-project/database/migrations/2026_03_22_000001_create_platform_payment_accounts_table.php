<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreatePlatformPaymentAccountsTable extends Migration
{
    public function up()
    {
        Schema::create('platform_payment_accounts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->tinyInteger('account_type')->comment('账户类型 1银行卡 2支付宝 3微信');
            $table->string('bank_name', 100)->nullable()->comment('银行名称（银行卡类型时必填）');
            $table->string('account_number', 100)->comment('账号');
            $table->string('account_name', 100)->comment('账户名');
            $table->string('qr_code_url', 255)->nullable()->comment('收款二维码URL（支付宝/微信）');
            $table->decimal('daily_limit', 18, 2)->default(0)->comment('每日限额');
            $table->tinyInteger('status')->default(1)->comment('状态 0停用 1启用');
            $table->integer('sort_order')->default(0)->comment('排序');
            $table->string('remark', 255)->nullable()->comment('备注');
            $table->timestamps();

            $table->index('account_type');
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('platform_payment_accounts');
    }
}
