<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddGlobalSwitchToOtcMerchants extends Migration
{
    public function up()
    {
        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->tinyInteger('global_switch_status')->default(1)->after('status')->comment('全局开关状态 1=开启 0=关闭');
            
            $table->index('global_switch_status');
        });
    }

    public function down()
    {
        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->dropIndex(['global_switch_status']);
            $table->dropColumn('global_switch_status');
        });
    }
}
