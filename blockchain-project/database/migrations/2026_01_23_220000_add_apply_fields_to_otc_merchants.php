<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddApplyFieldsToOtcMerchants extends Migration
{
    public function up()
    {
        Schema::table('otc_merchants', function (Blueprint $table) {
            // 添加申请相关字段
            $table->string('deposit_tx_hash', 66)->nullable()->after('deposit_time')->comment('保证金转账哈希');
            $table->string('id_card_front')->nullable()->after('id_card')->comment('身份证正面');
            $table->string('id_card_back')->nullable()->after('id_card_front')->comment('身份证反面');
            $table->string('id_card_hand')->nullable()->after('id_card_back')->comment('手持身份证');
            $table->string('business_license')->nullable()->after('id_card_hand')->comment('营业执照');
            $table->text('admin_note')->nullable()->after('kyc_status')->comment('管理员备注');
        });
    }

    public function down()
    {
        Schema::table('otc_merchants', function (Blueprint $table) {
            $table->dropColumn([
                'deposit_tx_hash',
                'id_card_front',
                'id_card_back',
                'id_card_hand',
                'business_license',
                'admin_note',
            ]);
        });
    }
}
