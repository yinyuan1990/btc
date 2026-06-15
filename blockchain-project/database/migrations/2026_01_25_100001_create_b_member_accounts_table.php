<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B端会员账户系统
 * 用于管理B端平台会员的USDT和CNY余额
 */
class CreateBMemberAccountsTable extends Migration
{
    public function up()
    {
        // B端会员账户表
        Schema::create('b_member_accounts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('b_merchant_id')->comment('所属B端商户ID');
            $table->string('member_user_id', 100)->comment('B端平台的会员ID');
            $table->string('member_user_name', 100)->nullable()->comment('会员姓名');
            $table->string('member_phone', 20)->nullable()->comment('会员手机号');
            $table->string('member_id_card', 50)->nullable()->comment('会员身份证号');
            
            // 余额字段
            $table->decimal('usdt_balance', 20, 6)->default(0)->comment('USDT余额');
            $table->decimal('usdt_frozen', 20, 6)->default(0)->comment('USDT冻结余额');
            $table->decimal('cny_balance', 20, 2)->default(0)->comment('CNY余额');
            $table->decimal('cny_frozen', 20, 2)->default(0)->comment('CNY冻结余额');
            
            // 统计字段
            $table->decimal('total_buy_amount', 20, 6)->default(0)->comment('累计买入USDT');
            $table->decimal('total_sell_amount', 20, 6)->default(0)->comment('累计卖出USDT');
            $table->unsignedInteger('total_orders')->default(0)->comment('总订单数');
            
            // 状态字段
            $table->enum('status', ['active', 'frozen', 'disabled'])->default('active')->comment('账户状态');
            $table->timestamp('last_trade_at')->nullable()->comment('最后交易时间');
            
            $table->timestamps();
            
            // 索引
            $table->index('b_merchant_id');
            $table->unique(['b_merchant_id', 'member_user_id'], 'unique_member');
            $table->index('status');
        });

        // B端会员余额变动日志表
        Schema::create('b_member_balance_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('account_id')->comment('账户ID');
            $table->enum('coin_type', ['usdt', 'cny'])->comment('币种类型');
            $table->decimal('amount', 20, 6)->comment('变动金额（正数=增加，负数=减少）');
            $table->decimal('balance_before', 20, 6)->comment('变动前余额');
            $table->decimal('balance_after', 20, 6)->comment('变动后余额');
            $table->string('type', 50)->comment('变动类型');
            $table->string('memo', 255)->nullable()->comment('备注');
            $table->unsignedBigInteger('related_id')->nullable()->comment('关联ID（订单ID等）');
            $table->string('related_type', 50)->nullable()->comment('关联类型');
            $table->timestamps();
            
            // 索引
            $table->index('account_id');
            $table->index('type');
            $table->index(['related_type', 'related_id']);
            $table->index('created_at');
        });

        // B端会员充值记录表
        Schema::create('b_member_deposits', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('account_id')->comment('账户ID');
            $table->unsignedBigInteger('b_merchant_id')->comment('B端商户ID');
            $table->string('member_user_id', 100)->comment('会员ID');
            
            $table->enum('coin_type', ['usdt', 'cny'])->comment('充值币种');
            $table->decimal('amount', 20, 6)->comment('充值金额');
            
            // USDT充值相关
            $table->string('from_address', 100)->nullable()->comment('转出地址');
            $table->string('to_address', 100)->nullable()->comment('充值地址');
            $table->string('tx_hash', 100)->nullable()->comment('交易哈希');
            $table->string('chain', 20)->default('BSC')->comment('链类型');
            
            // CNY充值相关
            $table->string('bank_name', 100)->nullable()->comment('银行名称');
            $table->string('bank_account', 100)->nullable()->comment('银行账号');
            $table->string('transfer_voucher', 255)->nullable()->comment('转账凭证');
            
            $table->enum('status', ['pending', 'confirmed', 'failed', 'rejected'])->default('pending')->comment('状态');
            $table->timestamp('confirmed_at')->nullable()->comment('确认时间');
            $table->unsignedBigInteger('confirmed_by')->nullable()->comment('确认人');
            $table->string('reject_reason', 255)->nullable()->comment('拒绝原因');
            
            $table->timestamps();
            
            // 索引
            $table->index('account_id');
            $table->index('b_merchant_id');
            $table->index('status');
            $table->index('tx_hash');
            $table->index('created_at');
        });

        // B端会员提现记录表
        Schema::create('b_member_withdrawals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('account_id')->comment('账户ID');
            $table->unsignedBigInteger('b_merchant_id')->comment('B端商户ID');
            $table->string('member_user_id', 100)->comment('会员ID');
            
            $table->enum('coin_type', ['usdt', 'cny'])->comment('提现币种');
            $table->decimal('amount', 20, 6)->comment('提现金额');
            $table->decimal('fee', 20, 6)->default(0)->comment('手续费');
            $table->decimal('actual_amount', 20, 6)->comment('实际到账金额');
            
            // USDT提现相关
            $table->string('to_address', 100)->nullable()->comment('提现地址');
            $table->string('tx_hash', 100)->nullable()->comment('交易哈希');
            $table->string('chain', 20)->default('BSC')->comment('链类型');
            
            // CNY提现相关
            $table->string('bank_name', 100)->nullable()->comment('银行名称');
            $table->string('bank_account', 100)->nullable()->comment('银行账号');
            $table->string('account_name', 100)->nullable()->comment('账户名');
            $table->string('transfer_voucher', 255)->nullable()->comment('转账凭证');
            
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'rejected'])->default('pending')->comment('状态');
            $table->timestamp('approved_at')->nullable()->comment('审核时间');
            $table->unsignedBigInteger('approved_by')->nullable()->comment('审核人');
            $table->timestamp('completed_at')->nullable()->comment('完成时间');
            $table->string('reject_reason', 255)->nullable()->comment('拒绝原因');
            
            $table->timestamps();
            
            // 索引
            $table->index('account_id');
            $table->index('b_merchant_id');
            $table->index('status');
            $table->index('tx_hash');
            $table->index('created_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('b_member_withdrawals');
        Schema::dropIfExists('b_member_deposits');
        Schema::dropIfExists('b_member_balance_logs');
        Schema::dropIfExists('b_member_accounts');
    }
}
