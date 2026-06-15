<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserWalletAddressesTable extends Migration
{
    public function up()
    {
        Schema::create('user_wallet_addresses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->string('chain', 20)->default('BSC')->comment('链类型');
            $table->string('address', 100)->comment('钱包地址');
            $table->string('remark', 255)->nullable()->comment('备注');
            $table->tinyInteger('is_default')->default(0)->comment('是否默认地址');
            $table->timestamps();
            
            $table->index('user_id');
            $table->index('address');
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_wallet_addresses');
    }
}
