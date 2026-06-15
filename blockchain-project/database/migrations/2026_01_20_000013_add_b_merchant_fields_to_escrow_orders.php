<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddBMerchantFieldsToEscrowOrders extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('b_merchant_id')->nullable()->after('merchant_id')->comment('B端商户ID');
            $table->string('b_merchant_no', 32)->nullable()->after('b_merchant_id')->comment('B端商户单号');
            
            $table->index('b_merchant_id');
            $table->index('b_merchant_no');
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropIndex(['b_merchant_id']);
            $table->dropIndex(['b_merchant_no']);
            $table->dropColumn(['b_merchant_id', 'b_merchant_no']);
        });
    }
}
