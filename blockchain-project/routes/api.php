<?php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

Route::match(['get', 'post'], '/broadcasting/auth', 'Api\BroadcastingAuthController@authenticate');
Broadcast::routes(['middleware' => ['auth:admin'], 'prefix' => 'admin']);

// 测试路由 - 已注释，避免污染 API 响应
// require_once "test_merchant.php";

$api = app('Dingo\Api\Routing\Router');

$webapiParams = ['version' => 'v1', 'prefix' => 'api', 'middleware' => 'setLang', 'namespace' => 'App\\Http\\Controllers\\Api'];
$appapiParams = ['version' => 'v1', 'prefix' => 'api/app', 'middleware' => 'setLang', 'namespace' => 'App\\Http\\Controllers\\Appapi'];

$api->group($webapiParams, function ($api) {
    require_once "yx_api.php";
    require_once "cwp_api.php";
    require_once "yjt_api.php";
    require_once "escrow_api.php";
    require_once "matching_engine_test.php";
    require_once "api_withdrawal.php";
});

$api->group($appapiParams, function ($api) {
    require_once "yx_appapi.php";
    require_once "cwp_appapi.php";
    require_once "yjt_appapi.php";
});

Route::prefix('api/b-merchant')->middleware('b.merchant.api.auth')->group(function () {
    Route::get('rate', 'Api\BMerchantApiController@getRate');
    Route::post('order/buy', 'Api\BMerchantApiController@createBuyOrder');
    Route::post('order/sell', 'Api\BMerchantApiController@createSellOrder');
    Route::post('order/{orderNo}/confirm-payment', 'Api\BMerchantApiController@confirmPayment');
    Route::post('order/{orderNo}/confirm-receipt', 'Api\BMerchantApiController@confirmReceipt');
    Route::post('order/{orderNo}/cancel', 'Api\BMerchantApiController@cancelOrder');
    Route::get('order/{orderNo}', 'Api\BMerchantApiController@getOrder');
    Route::get('order/list', 'Api\BMerchantApiController@getOrderList');
    Route::get('deposit/balance', 'Api\BMerchantApiController@getDepositBalance');
    Route::post('deposit/apply', 'Api\BMerchantApiController@applyDeposit');
    Route::post('withdraw/apply', 'Api\BMerchantApiController@applyWithdraw');
    Route::get('deposit/records', 'Api\BMerchantApiController@getDepositRecords');
    Route::get('withdraw/records', 'Api\BMerchantApiController@getWithdrawRecords');
});

require_once "admin_b_member.php";

// ==================== 外汇平台对接 API ====================
Route::prefix('forex')->group(function () {
    Route::post('order/buy', 'Api\ForexApiController@createBuyOrder');
    Route::post('order/sell', 'Api\ForexApiController@createSellOrder');
    Route::post('order/confirm-paid', 'Api\ForexApiController@confirmPaid');
    Route::get('order/status', 'Api\ForexApiController@orderStatus');
    Route::post('order/cancel', 'Api\ForexApiController@cancelOrder');
    Route::get('rate', 'Api\ForexApiController@getRate');

    // H5收银台接口（无需签名认证，通过token鉴权）
    Route::get('cashier/{token}', 'Api\ForexApiController@cashierInfo');
    Route::post('cashier/{token}/confirm-paid', 'Api\ForexApiController@cashierConfirmPaid');
    Route::post('cashier/{token}/upload', 'Api\ForexApiController@cashierUpload');
});
