<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\BMerchantApiControllerV2;

/*
|--------------------------------------------------------------------------
| B端会员API路由
|--------------------------------------------------------------------------
|
| 这些路由用于B端平台调用，管理会员账户和订单
|
*/

// B端API路由（需要API认证中间件）
Route::group(['middleware' => 'b.merchant.api.auth'], function () {
    
    // 汇率查询
    Route::get('rate', [BMerchantApiControllerV2::class, 'getRate']);
    
    // 订单管理
    Route::post('order/buy', [BMerchantApiControllerV2::class, 'createBuyOrder']);
    Route::post('order/sell', [BMerchantApiControllerV2::class, 'createSellOrder']);
    Route::post('order/{orderNo}/confirm-payment', [BMerchantApiControllerV2::class, 'confirmPayment']);
    Route::post('order/{orderNo}/confirm-receipt', [BMerchantApiControllerV2::class, 'confirmReceipt']);
    Route::post('order/{orderNo}/cancel', [BMerchantApiControllerV2::class, 'cancelOrder']);
    Route::get('order/{orderNo}', [BMerchantApiControllerV2::class, 'getOrder']);
    
    // 会员账户
    Route::get('member/balance', [BMerchantApiControllerV2::class, 'getMemberBalance']);
});
