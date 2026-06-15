<?php

return [

    'default' => env('FILESYSTEM_DRIVER', 'local'),

    'cloud' => env('FILESYSTEM_CLOUD', 's3'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
        ],

        'minio' => [
            'driver' => 's3',
            'key' => env('MINIO_ROOT_USER', 'otcadmin'),
            'secret' => env('MINIO_ROOT_PASSWORD', 'otcadmin123456'),
            'region' => env('MINIO_REGION', 'us-east-1'),
            'bucket' => env('MINIO_BUCKET', 'otc'),
            'endpoint' => env('MINIO_ENDPOINT', 'http://minio:9000'),
            'url' => env('MINIO_URL', 'http://localhost:9000/otc'),
            'use_path_style_endpoint' => true,
            'throw' => true,
        ],

        'qiniu' => [
            'driver' => 'qiniu',
            'access_key' => env('QINIU_ACCESS_KEY'),
            'secret_key' => env('QINIU_SECRET_KEY'),
            'bucket' => env('QINIU_BUCKET'),
            'domain' => env('QINIU_DOMAIN'),
        ],

        'oss' => [
            'driver' => 's3',
            'key' => env('MINIO_ROOT_USER', 'otcadmin'),
            'secret' => env('MINIO_ROOT_PASSWORD', 'otcadmin123456'),
            'region' => env('MINIO_REGION', 'us-east-1'),
            'bucket' => env('MINIO_BUCKET', 'otc'),
            'endpoint' => env('MINIO_ENDPOINT', 'http://minio:9000'),
            'url' => env('MINIO_URL', 'http://localhost:9000/otc'),
            'use_path_style_endpoint' => true,
            'throw' => true,
        ],

        'admin' => [
            'driver' => 'local',
            'root' => public_path('uploads'),
            'visibility' => 'public',
            'url' => env('APP_URL').'/uploads',
        ],

    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
