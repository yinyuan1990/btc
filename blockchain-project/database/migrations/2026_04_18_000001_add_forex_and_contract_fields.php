<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddForexAndContractFields extends Migration
{
    public function up()
    {
        // 外汇平台表
        if (!Schema::hasTable('forex_platforms')) {
            Schema::create('forex_platforms', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('name', 64)->comment('外汇平台名称');
                $table->string('appid', 64)->unique()->comment('接口AppID');
                $table->string('secret', 128)->comment('接口秘钥');
                $table->string('callback_url', 255)->nullable()->comment('回调地址');
                $table->string('wallet_address', 64)->nullable()->comment('TRON钱包地址（外汇池）');
                $table->json('ip_whitelist')->nullable()->comment('IP白名单');
                $table->tinyInteger('status')->default(1)->comment('1启用 0禁用');
                $table->timestamps();
            });
        }

        // 外汇池操作记录
        if (!Schema::hasTable('forex_pool_records')) {
            Schema::create('forex_pool_records', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('platform_id')->comment('外汇平台ID');
                $table->string('type', 16)->comment('deposit/withdraw/lock/release');
                $table->decimal('amount', 18, 6)->comment('USDT金额');
                $table->string('tx_hash', 66)->nullable();
                $table->string('order_no', 32)->nullable();
                $table->timestamps();
                $table->index('platform_id');
            });
        }

        // 手续费结算记录
        if (!Schema::hasTable('fee_settlement_logs')) {
            Schema::create('fee_settlement_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->decimal('total_fee', 18, 6)->comment('总手续费');
                $table->decimal('platform_amount', 18, 6)->default(0);
                $table->decimal('channel_amount', 18, 6)->default(0);
                $table->decimal('business_amount', 18, 6)->default(0);
                $table->decimal('forex_amount', 18, 6)->default(0);
                $table->string('tx_hash', 66)->nullable();
                $table->tinyInteger('status')->default(0)->comment('0待处理 1成功 2失败');
                $table->timestamps();
            });
        }

        // 给 escrow_orders 添加外汇相关字段
        if (Schema::hasTable('escrow_orders')) {
            Schema::table('escrow_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('escrow_orders', 'forex_order_id')) {
                    $table->string('forex_order_id', 64)->nullable()->after('chain_tx_hash')->comment('外汇平台订单号');
                }
                if (!Schema::hasColumn('escrow_orders', 'forex_wallet')) {
                    $table->string('forex_wallet', 64)->nullable()->after('forex_order_id')->comment('外汇会员钱包地址');
                }
                if (!Schema::hasColumn('escrow_orders', 'source')) {
                    $table->string('source', 16)->default('app')->after('forex_wallet')->comment('来源: app/forex/b_merchant');
                }
                if (!Schema::hasColumn('escrow_orders', 'pool_type')) {
                    $table->tinyInteger('pool_type')->default(1)->after('source')->comment('1商户池 2外汇池');
                }
                if (!Schema::hasColumn('escrow_orders', 'on_chain_fee')) {
                    $table->decimal('on_chain_fee', 18, 6)->default(0)->after('fee')->comment('链上手续费');
                }
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('fee_settlement_logs');
        Schema::dropIfExists('forex_pool_records');
        Schema::dropIfExists('forex_platforms');

        if (Schema::hasTable('escrow_orders')) {
            Schema::table('escrow_orders', function (Blueprint $table) {
                $cols = ['forex_order_id', 'forex_wallet', 'source', 'pool_type', 'on_chain_fee'];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('escrow_orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
}
