<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPaymentProofToEscrowOrders extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->string('payment_proof', 500)->nullable()->after('pay_type')->comment('付款凭证图片URL');
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropColumn('payment_proof');
        });
    }
}
