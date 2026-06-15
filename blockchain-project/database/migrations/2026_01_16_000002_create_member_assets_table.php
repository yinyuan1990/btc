<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMemberAssetsTable extends Migration
{
    public function up()
    {
        Schema::create('member_assets', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->comment('会员ID');
            $table->decimal('usdt_balance', 18, 6)->default(0)->comment('USDT账面余额');
            $table->decimal('usdt_frozen', 18, 6)->default(0)->comment('USDT冻结余额');
            $table->decimal('cny_balance', 18, 2)->default(0)->comment('CNY账面余额');
            $table->decimal('cny_frozen', 18, 2)->default(0)->comment('CNY冻结余额');
            $table->timestamps();
            $table->unique('user_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('member_assets');
    }
}
