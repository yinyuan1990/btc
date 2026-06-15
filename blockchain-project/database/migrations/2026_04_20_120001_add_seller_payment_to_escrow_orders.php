<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSellerPaymentToEscrowOrders extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->string('seller_name', 64)->nullable()->after('forex_platform_id')->comment('卖家收款人姓名');
            $table->string('seller_account', 128)->nullable()->after('seller_name')->comment('卖家收款账号');
            $table->string('seller_bank', 64)->nullable()->after('seller_account')->comment('卖家开户行');
            $table->string('seller_qr_code', 255)->nullable()->after('seller_bank')->comment('卖家收款二维码URL');
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropColumn(['seller_name', 'seller_account', 'seller_bank', 'seller_qr_code']);
        });
    }
}
