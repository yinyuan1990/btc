<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateEscrowAuditLogsTable extends Migration
{
    public function up()
    {
        Schema::create('escrow_audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->comment('操作用户ID');
            $table->string('action', 64)->comment('操作类型');
            $table->string('resource', 64)->comment('资源类型');
            $table->unsignedBigInteger('resource_id')->nullable()->comment('资源ID');
            $table->json('data')->nullable()->comment('操作数据');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');
            
            $table->index(['user_id', 'created_at']);
            $table->index(['resource', 'resource_id']);
            $table->index('action');
        });
    }

    public function down()
    {
        Schema::dropIfExists('escrow_audit_logs');
    }
}
