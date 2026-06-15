<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddC2cFloatRateToRateConfigs extends Migration
{
    public function up()
    {
        Schema::table('rate_configs', function (Blueprint $table) {
            $table->decimal('c2c_buy_float_rate', 8, 4)->nullable()->after('sell_float_rate');
            $table->decimal('c2c_sell_float_rate', 8, 4)->nullable()->after('c2c_buy_float_rate');
        });
    }

    public function down()
    {
        Schema::table('rate_configs', function (Blueprint $table) {
            $table->dropColumn(['c2c_buy_float_rate', 'c2c_sell_float_rate']);
        });
    }
}
