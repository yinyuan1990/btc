<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAssetLogsTable extends Migration
{
    public function up()
    {
        Schema::create('asset_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->comment('用户ID');
            $table->string('asset_type', 10)->comment('资产类型 USDT/CNY');
            $table->string('change_type', 30)->comment('变动类型');
            $table->decimal('amount', 18, 6)->comment('变动金额');
            $table->decimal('before_balance', 18, 6)->comment('变动前余额');
            $table->decimal('after_balance', 18, 6)->comment('变动后余额');
            $table->unsignedBigInteger('order_id')->nullable()->comment('关联订单ID');
            $table->string('remark', 255)->nullable()->comment('备注');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'asset_type']);
            $table->index('order_id');
            $table->index('created_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('asset_logs');
    }
}
