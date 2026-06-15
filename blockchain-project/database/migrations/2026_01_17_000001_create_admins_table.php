<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAdminsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('username', 50)->unique()->comment('用户名');
            $table->string('password')->comment('密码');
            $table->string('phone', 20)->nullable()->comment('手机号');
            $table->string('email', 100)->nullable()->comment('邮箱');
            $table->string('role', 20)->default('operator')->comment('角色：super_admin, operator, customer_service');
            $table->json('permissions')->nullable()->comment('权限列表');
            $table->tinyInteger('status')->default(1)->comment('状态：1正常 0禁用');
            $table->boolean('two_factor_enabled')->default(false)->comment('是否启用二次验证');
            $table->string('two_factor_type', 20)->nullable()->comment('二次验证类型：sms, google');
            $table->string('two_factor_secret')->nullable()->comment('二次验证密钥');
            $table->string('last_login_ip', 50)->nullable()->comment('最后登录IP');
            $table->timestamp('last_login_time')->nullable()->comment('最后登录时间');
            $table->timestamps();
            
            $table->index('username');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('admins');
    }
}
