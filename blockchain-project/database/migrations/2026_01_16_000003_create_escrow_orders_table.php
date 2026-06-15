<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEscrowOrdersTable extends Migration
{
    public function up()
    {
        Schema::create('escrow_orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('order_no', 32)->unique()->comment('订单号');
            $table->unsignedBigInteger('member_id')->comment('会员ID');
            $table->unsignedBigInteger('merchant_id')->comment('承兑商ID');
            $table->tinyInteger('order_type')->comment('1买USDT 2卖USDT');
            $table->decimal('usdt_amount', 18, 6)->comment('USDT数量');
            $table->decimal('cny_amount', 18, 2)->comment('CNY金额');
            $table->decimal('price', 18, 4)->comment('单价CNY/USDT');
            $table->decimal('fee', 18, 6)->default(0)->comment('手续费USDT');
            $table->tinyInteger('status')->default(0)->comment('0待匹配1已锁定2已付款3已完成4已取消5仲裁中');
            $table->boolean('is_arbitrated')->default(false)->comment('是否仲裁');
            $table->string('chain_order_id', 66)->nullable()->comment('链上订单ID');
            $table->string('chain_tx_hash', 66)->nullable()->comment('链上交易哈希');
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['member_id', 'status']);
            $table->index(['merchant_id', 'status']);
            $table->index('order_no');
        });
    }

    public function down()
    {
        Schema::dropIfExists('escrow_orders');
    }
}
