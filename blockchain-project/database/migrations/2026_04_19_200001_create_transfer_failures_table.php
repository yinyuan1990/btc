<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTransferFailuresTable extends Migration
{
    public function up()
    {
        Schema::create('transfer_failures', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('order_id')->index();
            $table->string('order_no', 50)->index();
            $table->string('scene', 30)->comment('release=释放, arbitration=仲裁, cancel=取消');
            $table->string('to_address', 100)->default('');
            $table->decimal('amount', 20, 6)->default(0);
            $table->text('error_message');
            $table->string('status', 20)->default('pending')->comment('pending/retrying/resolved/ignored');
            $table->string('resolved_tx_hash', 100)->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable()->comment('处理人admin_id');
            $table->text('admin_note')->nullable();
            $table->tinyInteger('retry_count')->default(0);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('transfer_failures');
    }
}
