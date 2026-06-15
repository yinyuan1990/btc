<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为订单表添加B端会员账户关联字段
 */
class AddBMemberAccountToOrders extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('b_member_account_id')->nullable()->after('b_merchant_id')->comment('B端会员账户ID');
            
            $table->index('b_member_account_id');
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropIndex(['b_member_account_id']);
            $table->dropColumn('b_member_account_id');
        });
    }
}
