<?php

use App\Http\Controllers\Api\WithdrawalController;
use App\Http\Controllers\Api\MerchantWithdrawalController;

/*
|--------------------------------------------------------------------------
| 提现相关 API 路由
|--------------------------------------------------------------------------
*/

// 用户端 USDT 提币
$api->group(['middleware' => 'auth:api'], function ($api) {
    $api->get('withdrawal/config', 'WithdrawalController@getConfig');
    $api->post('withdrawal/create', 'WithdrawalController@create');
    $api->get('withdrawal/list', 'WithdrawalController@list');
    $api->get('withdrawal/detail/{id}', 'WithdrawalController@detail');
    $api->post('withdrawal/send-sms', 'WithdrawalController@sendSmsCode');
});

// 承兑商端 CNY 提现
$api->group(['middleware' => ['auth:api', 'merchant'], 'prefix' => 'merchant'], function ($api) {
    $api->get('withdrawal/config', 'MerchantWithdrawalController@getConfig');
    $api->get('withdrawal/payment-methods', 'MerchantWithdrawalController@getPaymentMethods');
    $api->post('withdrawal/calculate-fee', 'MerchantWithdrawalController@calculateFee');
    $api->post('withdrawal/create', 'MerchantWithdrawalController@create');
    $api->get('withdrawal/list', 'MerchantWithdrawalController@list');
    $api->get('withdrawal/detail/{id}', 'MerchantWithdrawalController@detail');
});
