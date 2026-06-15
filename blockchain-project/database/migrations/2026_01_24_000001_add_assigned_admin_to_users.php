<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddAssignedAdminToUsers extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->integer('assigned_admin_id')->nullable()->after('user_id')->comment('负责客服ID');
            $table->string('assigned_admin_name')->nullable()->after('assigned_admin_id')->comment('负责客服名称');
            $table->timestamp('assigned_at')->nullable()->after('assigned_admin_name')->comment('认领时间');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['assigned_admin_id', 'assigned_admin_name', 'assigned_at']);
        });
    }
}
