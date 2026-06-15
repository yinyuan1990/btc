<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;

/**
 * 区块链服务工厂
 * 根据配置自动选择BSC或TRON服务
 */
class BlockchainServiceFactory
{
    /**
     * 创建区块链服务实例
     * 
     * @return BlockchainServiceInterface
     * @throws \Exception
     */
    public static function create(): BlockchainServiceInterface
    {
        $chain = config('blockchain.chain', 'tron');
        
        Log::info('创建区块链服务', ['chain' => $chain]);
        
        switch ($chain) {
            case 'tron':
                // 优先使用 V2 版本（使用 iexbase/tron-api 库）
                if (class_exists(\IEXBase\TronAPI\Tron::class)) {
                    return app(\App\Services\Blockchain\TronContractServiceV2::class);
                }
                // 降级到 V1 版本（基础实现）
                return app(\App\Services\Blockchain\TronContractService::class);
                
            case 'bsc':
                return app(\App\Services\Blockchain\BSCContractService::class);
                
            default:
                throw new \Exception("不支持的区块链类型: {$chain}");
        }
    }

    /**
     * 获取当前使用的区块链类型
     * 
     * @return string
     */
    public static function getChainType(): string
    {
        return config('blockchain.chain', 'tron');
    }

    /**
     * 是否使用TRON
     * 
     * @return bool
     */
    public static function isTron(): bool
    {
        return self::getChainType() === 'tron';
    }

    /**
     * 是否使用BSC
     * 
     * @return bool
     */
    public static function isBsc(): bool
    {
        return self::getChainType() === 'bsc';
    }
}
