<?php

/**
 * 撮合引擎测试路由
 */

$api->group(['prefix' => 'matching-engine'], function ($api) {
    // 测试连接
    $api->get('test/connection', 'MatchingEngineTestController@testConnection');
    
    // 测试提交订单
    $api->post('test/submit-order', 'MatchingEngineTestController@testSubmitOrder');
    
    // 测试查询订单
    $api->get('test/order/{orderId}', 'MatchingEngineTestController@testGetOrder');
    
    // 测试获取订单簿
    $api->get('test/orderbook', 'MatchingEngineTestController@testGetOrderbook');
});
