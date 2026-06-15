<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWithdrawalRecordsTable extends Migration
{
    public function up()
    {
        Schema::create('withdrawal_records', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('chain', 20)->default('BSC');
            $table->string('to_address', 100)->comment('提币地址');
            $table->decimal('amount', 20, 6)->comment('USDT数量');
            $table->decimal('gas_fee', 20, 6)->comment('Gas费');
            $table->decimal('actual_amount', 20, 6)->comment('实际到账金额');
            $table->string('tx_hash', 100)->nullable()->comment('交易哈希');
            $table->string('status', 20)->default('pending')->comment('pending=待审核 approved=已批准 processing=处理中 completed=已完成 rejected=已拒绝');
            $table->unsignedBigInteger('admin_id')->nullable()->comment('审核管理员ID');
            $table->string('reject_reason', 255)->nullable()->comment('拒绝原因');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('status');
            $table->index('tx_hash');
        });
    }

    public function down()
    {
        Schema::dropIfExists('withdrawal_records');
    }
}
