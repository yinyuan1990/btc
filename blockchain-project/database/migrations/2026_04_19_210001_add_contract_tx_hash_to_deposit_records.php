<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddContractTxHashToDepositRecords extends Migration
{
    public function up()
    {
        Schema::table('deposit_records', function (Blueprint $table) {
            $table->string('contract_tx_hash', 120)->nullable()->after('status')
                ->comment('合约充值交易哈希');
        });
    }

    public function down()
    {
        Schema::table('deposit_records', function (Blueprint $table) {
            $table->dropColumn('contract_tx_hash');
        });
    }
}
