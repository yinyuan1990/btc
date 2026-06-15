<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Escrow\OrderController;
use App\Http\Controllers\Api\Escrow\AssetController;
use App\Http\Controllers\Api\Escrow\RateController;
use App\Http\Controllers\Api\Escrow\ListingController;
use App\Http\Controllers\Api\Escrow\ChatController;
use App\Http\Controllers\Api\Escrow\ProofController;

/*
|--------------------------------------------------------------------------
| Escrow API Routes
|--------------------------------------------------------------------------
*/

Route::prefix('escrow')->group(function () {

    // 公开接口
    Route::get('rate/okx', [RateController::class, 'getOkxRate']);
    Route::get('listing/list', [ListingController::class, 'list']);
    Route::get('listing/{id}', [ListingController::class, 'detail']);

    // 需要登录的接口
    Route::middleware('auth:api')->group(function () {

        // 资产
        Route::get('asset/balance', [AssetController::class, 'getBalance']);

        // 订单
        Route::post('order/create', [OrderController::class, 'create']);
        Route::get('order/list', [OrderController::class, 'list']);
        Route::get('order/{id}', [OrderController::class, 'detail']);
        Route::post('order/{id}/confirm-paid', [OrderController::class, 'confirmPaid']);
        Route::post('order/{id}/cancel', [OrderController::class, 'cancel']);

        // 聊天
        Route::get('chat/{orderId}', [ChatController::class, 'list']);
        Route::post('chat/send', [ChatController::class, 'send']);

        // 凭证
        Route::post('proof/upload', [ProofController::class, 'upload']);
        Route::get('proof/{orderId}', [ProofController::class, 'list']);
    });
});
