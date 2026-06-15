<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWithdrawalSystemTables extends Migration
{
    public function up()
    {
        // USDT 提币订单表
        Schema::create('usdt_withdrawals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index()->comment('用户ID');
            $table->string('address', 42)->comment('BSC 提币地址');
            $table->decimal('amount', 20, 8)->comment('提币数量');
            $table->decimal('gas_fee', 20, 8)->default(0)->comment('Gas 费（USDT 等值）');
            $table->decimal('total_amount', 20, 8)->comment('总扣减金额');
            $table->enum('status', ['pending', 'processing', 'completed', 'rejected', 'failed'])
                ->default('pending')->index()->comment('状态：待审核/处理中/已完成/已拒绝/转账失败');
            $table->string('tx_hash', 66)->nullable()->comment('交易哈希');
            $table->text('reject_reason')->nullable()->comment('拒绝原因');
            $table->text('fail_reason')->nullable()->comment('失败原因');
            $table->unsignedBigInteger('approved_by')->nullable()->comment('审核人ID');
            $table->timestamp('approved_at')->nullable()->comment('审核时间');
            $table->timestamp('completed_at')->nullable()->comment('完成时间');
            $table->timestamps();
            $table->softDeletes();
            
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });

        // CNY 提现订单表
        Schema::create('cny_withdrawals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('merchant_id')->index()->comment('承兑商ID');
            $table->decimal('amount', 20, 2)->comment('提现金额');
            $table->decimal('fee', 20, 2)->default(0)->comment('手续费');
            $table->decimal('actual_amount', 20, 2)->comment('到账金额');
            $table->enum('payment_method', ['bank', 'alipay', 'wechat'])->comment('收款方式');
            $table->text('payment_account')->comment('收款账户信息（加密）');
            $table->string('account_name', 100)->comment('账户名称');
            $table->string('account_number_masked', 50)->comment('账号（脱敏）');
            $table->enum('status', ['pending', 'processing', 'completed', 'rejected', 'failed'])
                ->default('pending')->index()->comment('状态：待审核/处理中/已完成/已拒绝/打款失败');
            $table->text('reject_reason')->nullable()->comment('拒绝原因');
            $table->text('fail_reason')->nullable()->comment('失败原因');
            $table->string('payment_voucher')->nullable()->comment('打款凭证');
            $table->unsignedBigInteger('approved_by')->nullable()->comment('审核人ID');
            $table->timestamp('approved_at')->nullable()->comment('审核时间');
            $table->timestamp('completed_at')->nullable()->comment('到账时间');
            $table->timestamps();
            $table->softDeletes();
            
            $table->foreign('merchant_id')->references('id')->on('otc_merchants')->onDelete('cascade');
        });

        // 提现配置表
        Schema::create('withdrawal_configs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->enum('type', ['usdt', 'cny'])->unique()->comment('类型');
            $table->decimal('min_amount', 20, 8)->default(0)->comment('最小提现额');
            $table->decimal('daily_limit', 20, 8)->default(0)->comment('单日限额');
            $table->json('fee_rules')->nullable()->comment('手续费规则');
            $table->decimal('gas_fee_min', 20, 8)->nullable()->comment('Gas 费最小值');
            $table->decimal('gas_fee_max', 20, 8)->nullable()->comment('Gas 费最大值');
            $table->boolean('enabled')->default(true)->comment('是否启用');
            $table->text('notice')->nullable()->comment('提现须知');
            $table->timestamps();
        });

        // 用户余额表增加冻结字段
        if (!Schema::hasColumn('user_wallet', 'usdt_frozen')) {
            Schema::table('user_wallet', function (Blueprint $table) {
                $table->decimal('usdt_frozen', 20, 8)->default(0)->after('usdt')->comment('USDT 冻结余额');
            });
        }

        // 承兑商账户表增加冻结字段
        if (!Schema::hasColumn('otc_merchants', 'cny_frozen')) {
            Schema::table('otc_merchants', function (Blueprint $table) {
                $table->decimal('cny_frozen', 20, 2)->default(0)->after('balance')->comment('CNY 冻结余额');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('usdt_withdrawals');
        Schema::dropIfExists('cny_withdrawals');
        Schema::dropIfExists('withdrawal_configs');
        
        if (Schema::hasColumn('user_wallet', 'usdt_frozen')) {
            Schema::table('user_wallet', function (Blueprint $table) {
                $table->dropColumn('usdt_frozen');
            });
        }
        
        if (Schema::hasColumn('otc_merchants', 'cny_frozen')) {
            Schema::table('otc_merchants', function (Blueprint $table) {
                $table->dropColumn('cny_frozen');
            });
        }
    }
}
