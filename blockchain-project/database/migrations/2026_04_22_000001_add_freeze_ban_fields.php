<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddFreezeBanFields extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('freeze_until')->nullable()->after('status');
            $table->string('freeze_reason', 500)->nullable()->after('freeze_until');
        });

        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->timestamp('freeze_until')->nullable()->after('status');
        });
    }

    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['freeze_until', 'freeze_reason']);
        });
        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->dropColumn('freeze_until');
        });
    }
}
