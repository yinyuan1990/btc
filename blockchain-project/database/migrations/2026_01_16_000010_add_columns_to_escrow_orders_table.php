<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddColumnsToEscrowOrdersTable extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('match_order_id')->nullable()->after('merchant_id')->comment('撮合匹配的订单ID');
            $table->timestamp('timeout_at')->nullable()->after('cancelled_at')->comment('超时时间');
            $table->index('timeout_at');
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropIndex(['timeout_at']);
            $table->dropColumn(['match_order_id', 'timeout_at']);
        });
    }
}
