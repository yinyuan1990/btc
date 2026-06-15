<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddContractBalanceToMerchants extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('otc_merchants', function (Blueprint $table) {
            // 合约中的总余额
            $table->decimal('contract_balance', 20, 6)->default(0)->after('deposit_amount')->comment('合约托管总余额');
            
            // 合约中的锁定余额（订单中）
            $table->decimal('contract_locked_balance', 20, 6)->default(0)->after('contract_balance')->comment('合约锁定余额');
            
            // 合约中的可用余额（可以挂单的）
            $table->decimal('contract_available_balance', 20, 6)->default(0)->after('contract_locked_balance')->comment('合约可用余额');
            
            // 钱包地址
            $table->string('wallet_address', 100)->nullable()->after('contract_available_balance')->comment('BSC钱包地址');
            
            // 最后同步时间
            $table->timestamp('balance_synced_at')->nullable()->after('wallet_address')->comment('余额最后同步时间');
            
            // 索引
            $table->index('wallet_address');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->dropColumn([
                'contract_balance',
                'contract_locked_balance',
                'contract_available_balance',
                'wallet_address',
                'balance_synced_at'
            ]);
        });
    }
}
