<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 7个问题解决方案 - 数据库迁移
 * 
 * 添加字段：
 * 1. escrow_orders 表：contract_locked_at, pay_type, actual_amount
 * 2. otc_merchants 表：last_order_at, total_orders, success_rate, referrer_id, agent_id
 */
class AddFieldsFor7Problems extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 修改 escrow_orders 表
        Schema::table('escrow_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('escrow_orders', 'contract_locked_at')) {
                $table->timestamp('contract_locked_at')->nullable()->comment('合约锁定时间');
            }
            if (!Schema::hasColumn('escrow_orders', 'pay_type')) {
                $table->string('pay_type', 20)->nullable()->comment('收款方式：bank/alipay/wechat');
            }
            if (!Schema::hasColumn('escrow_orders', 'actual_amount')) {
                $table->decimal('actual_amount', 20, 6)->default(0)->comment('实际金额（扣除手续费后）');
            }
        });

        // 修改 otc_merchants 表
        Schema::table('otc_merchants', function (Blueprint $table) {
            if (!Schema::hasColumn('otc_merchants', 'last_order_at')) {
                $table->timestamp('last_order_at')->nullable()->comment('最后接单时间');
            }
            if (!Schema::hasColumn('otc_merchants', 'total_orders')) {
                $table->integer('total_orders')->default(0)->comment('总订单数');
            }
            if (!Schema::hasColumn('otc_merchants', 'success_rate')) {
                $table->decimal('success_rate', 5, 2)->default(0)->comment('成功率（%）');
            }
            if (!Schema::hasColumn('otc_merchants', 'referrer_id')) {
                $table->unsignedBigInteger('referrer_id')->nullable()->comment('推荐人ID（承兑商）');
            }
            if (!Schema::hasColumn('otc_merchants', 'agent_id')) {
                $table->unsignedBigInteger('agent_id')->nullable()->comment('总代理ID（承兑商）');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropColumn(['contract_locked_at', 'pay_type', 'actual_amount']);
        });

        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->dropColumn(['last_order_at', 'total_orders', 'success_rate', 'referrer_id', 'agent_id']);
        });
    }
}
