<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateConfigHistoriesTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
    {
        Schema::create('config_histories', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('key', 100)->comment('配置键');
            $table->text('old_value')->nullable()->comment('旧值（JSON格式）');
            $table->text('new_value')->comment('新值（JSON格式）');
            $table->unsignedBigInteger('admin_id')->comment('操作管理员ID');
            $table->string('reason', 500)->comment('修改原因');
            $table->timestamp('created_at')->useCurrent()->comment('创建时间');
            
            $table->index('key');
            $table->index('admin_id');
            $table->index('created_at');
            
            $table->foreign('admin_id')->references('id')->on('admins')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down()
    {
        Schema::dropIfExists('config_histories');
    }
}
