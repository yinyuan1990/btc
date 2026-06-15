<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddForexPlatformIdToOrders extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('escrow_orders', 'forex_platform_id')) {
                $table->unsignedBigInteger('forex_platform_id')->nullable()->after('forex_wallet')
                      ->comment('外汇平台ID');
                $table->index('forex_platform_id');
            }
            if (!Schema::hasColumn('escrow_orders', 'member_pay_info')) {
                $table->json('member_pay_info')->nullable()->after('forex_platform_id')
                      ->comment('外汇会员收款信息(卖U时)');
            }
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            if (Schema::hasColumn('escrow_orders', 'forex_platform_id')) {
                $table->dropColumn('forex_platform_id');
            }
            if (Schema::hasColumn('escrow_orders', 'member_pay_info')) {
                $table->dropColumn('member_pay_info');
            }
        });
    }
}
