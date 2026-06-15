<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAdminLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('admin_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('admin_id')->nullable()->comment('管理员ID');
            $table->string('admin_name', 50)->nullable()->comment('管理员用户名');
            $table->string('type', 50)->comment('操作类型');
            $table->text('content')->comment('操作内容');
            $table->json('before_data')->nullable()->comment('操作前数据');
            $table->json('after_data')->nullable()->comment('操作后数据');
            $table->string('ip', 50)->comment('IP地址');
            $table->text('user_agent')->nullable()->comment('User Agent');
            $table->string('result', 20)->default('success')->comment('操作结果：success, failed');
            $table->text('error_message')->nullable()->comment('错误信息');
            $table->timestamp('created_at')->useCurrent()->comment('创建时间');
            
            $table->index('admin_id');
            $table->index('type');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('admin_logs');
    }
}
