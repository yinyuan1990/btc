<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Blockchain Type
    |--------------------------------------------------------------------------
    |
    | 区块链类型：tron
    |
    */
    'chain' => env('BLOCKCHAIN_CHAIN', 'tron'),

    // 兼容旧版 ContractController 读取
    'escrow_contract' => env('TRON_ESCROW_ADDRESS', ''),
    'platform_wallet' => env('TRON_PLATFORM_ADDRESS', ''),
    'rpc_url' => env('TRON_API_URL', 'https://tron-mainnet.gateway.tatum.io'),

    /*
    |--------------------------------------------------------------------------
    | TRON Configuration (主网)
    |--------------------------------------------------------------------------
    |
    | TRON区块链配置
    |
    */
    'tron' => [
        'api_url' => env('TRON_API_URL', 'https://tron-mainnet.gateway.tatum.io'),

        // API Key（https://www.trongrid.io 申请，写入 TRON-PRO-API-KEY 头）
        'api_key' => env('TRON_API_KEY', ''),

        // USDT（TRC20）合约 — 主网地址
        'usdt_address' => env('TRON_USDT_ADDRESS', 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t'),
        
        // USDT精度（TRON USDT是6位）
        'usdt_decimals' => 6,
        
        // 托管合约地址
        'escrow_address' => env('TRON_ESCROW_ADDRESS', ''),
        
        // 平台钱包
        'platform_address' => env('TRON_PLATFORM_ADDRESS', ''),
        'platform_private_key' => env('TRON_PLATFORM_PRIVATE_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | BSC Configuration (已废弃，保留用于数据迁移)
    |--------------------------------------------------------------------------
    */
    'bsc' => [
        'rpc_url' => env('BSC_RPC_URL', 'https://data-seed-prebsc-1-s1.binance.org:8545/'),
        'chain_id' => env('BSC_CHAIN_ID', 97),
        'usdt_address' => env('BSC_USDT_ADDRESS', '0x337610d27c682E347C9cD60BD4b3b107C9d34dDd'),
        'usdt_decimals' => 18,
    ],

    /*
    |--------------------------------------------------------------------------
    | Transaction Settings
    |--------------------------------------------------------------------------
    |
    | 交易相关配置
    |
    */
    'confirmation_blocks' => env('CONFIRMATION_BLOCKS', 19), // TRON确认块数
    'max_wait_time' => env('MAX_WAIT_TIME', 60), // 秒
];
