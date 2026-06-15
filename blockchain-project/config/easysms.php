<?php

return [
    // HTTP 请求的超时时间（秒）
    'timeout' => 5.0,

    // 默认发送配置
    'default' => [
        'strategy' => \Overtrue\EasySms\Strategies\OrderStrategy::class,
        'gateways' => [
            env('SMS_GATEWAY', 'huanxun'),
        ],
    ],

    // 可用的网关配置
    'gateways' => [
        'errorlog' => [
            'file' => '/tmp/easy-sms.log',
        ],

        // 环讯短信
        'huanxun' => [
            'sp_code' => env('SMS_SP_CODE'),
            'login_name' => env('SMS_LOGIN_NAME'),
            'password' => env('SMS_PASSWORD'),
        ],

        // 网建短信通（保留）
        'unnameable' => [
            'uid' => env('SMS_UID'),
            'pw' => env('SMS_PASSWORD'),
        ],
    ],
];
