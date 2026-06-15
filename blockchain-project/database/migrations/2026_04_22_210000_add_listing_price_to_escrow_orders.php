<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddListingPriceToEscrowOrders extends Migration
{
    public function up()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('match_listing_id')->nullable()->after('merchant_id');
            $table->decimal('listing_price', 18, 4)->nullable()->after('price');
        });
    }

    public function down()
    {
        Schema::table('escrow_orders', function (Blueprint $table) {
            $table->dropColumn(['match_listing_id', 'listing_price']);
        });
    }
}
