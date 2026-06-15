<?php

return [
    // WeBASE 配置
    'webase_url' => env('WEBASE_URL', 'http://localhost:5002'),
    'contract_address' => env('ESCROW_CONTRACT_ADDRESS', ''),
    'platform_address' => env('PLATFORM_WALLET_ADDRESS', ''),

    // 撮合引擎配置
    'lumin_engine_url' => env('LUMIN_ENGINE_URL', 'http://localhost:8080'),
    'lumin_engine_timeout' => env('LUMIN_ENGINE_TIMEOUT', 10),

    // 管理员用户ID列表
    'admin_user_ids' => array_filter(explode(',', env('ADMIN_USER_IDS', '1'))),

    // 订单配置
    'order' => [
        'min_cny_amount' => 500,      // 最小交易金额（CNY）
        'max_cny_amount' => 50000,    // 最大交易金额（CNY）
        'payment_timeout_minutes' => 30, // 付款超时时间（分钟）
    ],

    // 手续费配置
    'fee' => [
        'rate' => 0.001,  // 手续费率 0.1%
    ],

    // OKX 配置
    'okx' => [
        'base_uri' => env('OKX_BASE_URI', 'https://www.okx.com'), // OKX API地址
        'api_key' => env('OKX_API_KEY', ''),
        'api_secret' => env('OKX_API_SECRET', ''),
        'passphrase' => env('OKX_PASSPHRASE', ''),
        'float_rate' => env('OKX_FLOAT_RATE', 0.0005), // 汇率上浮比例 0.05%
    ],

    // 提现配置
    'withdraw' => [
        'min_usdt' => 10,           // USDT最小提现金额
        'min_cny' => 100,           // CNY最小提现金额
        'usdt_fee_rate' => 0.001,   // USDT提现手续费率 0.1%
        'cny_fee_rate' => 0.002,    // CNY提现手续费率 0.2%
    ],

    // 银行API配置（凭证自动校验）
    'bank' => [
        'api_url' => env('BANK_API_URL', ''),           // 银行API地址
        'api_key' => env('BANK_API_KEY', ''),           // API密钥
        'cert_path' => env('BANK_CERT_PATH', ''),       // 证书路径
        'account' => env('BANK_ACCOUNT', ''),           // 平台收款账号
        'auto_verify' => env('BANK_AUTO_VERIFY', false), // 是否启用自动验证
    ],

    // 支付宝配置
    'alipay' => [
        'app_id' => env('ALIPAY_APP_ID', ''),
        'private_key' => env('ALIPAY_PRIVATE_KEY', ''),
        'public_key' => env('ALIPAY_PUBLIC_KEY', ''),
        'account' => env('ALIPAY_ACCOUNT', ''),
    ],

    // 微信支付配置
    'wechat' => [
        'app_id' => env('WECHAT_APP_ID', ''),
        'mch_id' => env('WECHAT_MCH_ID', ''),
        'api_key' => env('WECHAT_API_KEY', ''),
    ],

    // OCR识别配置（降级方案）
    'ocr' => [
        'api_url' => env('OCR_API_URL', ''),            // OCR API地址
        'api_key' => env('OCR_API_KEY', ''),            // API密钥
        'provider' => env('OCR_PROVIDER', 'aliyun'),    // 服务商：aliyun, tencent, baidu
    ],

    // OSS 配置（凭证上传）
    'oss' => [
        'access_key_id' => env('OSS_ACCESS_KEY_ID'),
        'access_key_secret' => env('OSS_ACCESS_KEY_SECRET'),
        'bucket' => env('OSS_BUCKET'),
        'endpoint' => env('OSS_ENDPOINT'),
        'url' => env('OSS_URL'),
    ],
];
