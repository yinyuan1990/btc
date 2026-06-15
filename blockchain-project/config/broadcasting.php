<?php

return [

    'default' => env('BROADCAST_DRIVER', 'redis'),

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'key' => 'escrow-key',
            'secret' => 'escrow-secret',
            'app_id' => 'escrow-app',
            'options' => [
                'cluster' => 'mt1',
                'useTLS' => false,
                'host' => '127.0.0.1',
                'port' => 6001,
                'scheme' => 'http',
            ],
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
