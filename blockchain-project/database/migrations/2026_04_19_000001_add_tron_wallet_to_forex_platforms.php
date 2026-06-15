<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTronWalletToForexPlatforms extends Migration
{
    public function up()
    {
        Schema::table('forex_platforms', function (Blueprint $table) {
            if (!Schema::hasColumn('forex_platforms', 'tron_address')) {
                $table->string('tron_address', 64)->nullable()->after('wallet_address')
                      ->comment('系统生成的TRON地址(外汇池专用)');
            }
            if (!Schema::hasColumn('forex_platforms', 'tron_private_key')) {
                $table->text('tron_private_key')->nullable()->after('tron_address')
                      ->comment('加密存储的私钥');
            }
            if (!Schema::hasColumn('forex_platforms', 'pool_balance')) {
                $table->decimal('pool_balance', 18, 6)->default(0)->after('tron_private_key')
                      ->comment('外汇池余额(DB层追踪)');
            }
            if (!Schema::hasColumn('forex_platforms', 'total_deposited')) {
                $table->decimal('total_deposited', 18, 6)->default(0)->after('pool_balance')
                      ->comment('累计充入合约');
            }
        });
    }

    public function down()
    {
        Schema::table('forex_platforms', function (Blueprint $table) {
            foreach (['tron_address', 'tron_private_key', 'pool_balance', 'total_deposited'] as $col) {
                if (Schema::hasColumn('forex_platforms', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
}
