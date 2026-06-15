<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class CreateRateConfigsTable extends Migration
{
    public function up()
    {
        Schema::create('rate_configs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->decimal('base_rate', 10, 4)->comment('基础汇率');
            $table->decimal('buy_float_rate', 10, 4)->default(0.005)->comment('买入上浮比例(如0.005表示0.5%)');
            $table->decimal('sell_float_rate', 10, 4)->default(0.003)->comment('卖出下浮比例(如0.003表示0.3%)');
            $table->timestamp('effective_at')->nullable()->comment('生效时间');
            $table->tinyInteger('status')->default(1)->comment('状态:0=待生效,1=已生效,2=已失效');
            $table->unsignedBigInteger('created_by')->nullable()->comment('创建人');
            $table->timestamps();
            
            $table->index('status');
            $table->index('effective_at');
        });

        // 插入默认配置
        DB::table('rate_configs')->insert([
            'base_rate' => 7.29,
            'buy_float_rate' => 0.005,
            'sell_float_rate' => 0.003,
            'effective_at' => now(),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down()
    {
        Schema::dropIfExists('rate_configs');
    }
}
