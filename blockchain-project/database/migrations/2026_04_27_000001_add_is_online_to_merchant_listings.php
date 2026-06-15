<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddIsOnlineToMerchantListings extends Migration
{
    public function up()
    {
        Schema::table('merchant_listings', function (Blueprint $table) {
            $table->tinyInteger('is_online')->default(1)->comment('1在线 0离线')->after('status');
        });
    }

    public function down()
    {
        Schema::table('merchant_listings', function (Blueprint $table) {
            $table->dropColumn('is_online');
        });
    }
}
