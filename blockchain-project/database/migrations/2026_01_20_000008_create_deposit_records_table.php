<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDepositRecordsTable extends Migration
{
    public function up()
    {
        Schema::create('deposit_records', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('chain', 20)->default('BSC');
            $table->string('tx_hash', 100)->unique()->comment('交易哈希');
            $table->string('from_address', 100)->comment('发送地址');
            $table->string('to_address', 100)->comment('接收地址');
            $table->decimal('amount', 20, 6)->comment('USDT数量');
            $table->unsignedBigInteger('block_height')->nullable()->comment('区块高度');
            $table->integer('confirmations')->default(0)->comment('确认数');
            $table->string('status', 20)->default('pending')->comment('pending=确认中 confirmed=已确认 failed=失败');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('status');
        });
    }

    public function down()
    {
        Schema::dropIfExists('deposit_records');
    }
}
