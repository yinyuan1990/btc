<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

/**
 * TRON智能合约服务
 * 实现BlockchainServiceInterface接口
 */
class TronContractService implements BlockchainServiceInterface
{
    private $apiUrl;
    private $apiKey;
    private $escrowAddress;
    private $usdtAddress;
    private $platformAddress;
    private $platformPrivateKey;

    public function __construct()
    {
        $this->apiUrl = config('blockchain.tron.api_url');
        $this->apiKey = config('blockchain.tron.api_key');
        $this->escrowAddress = config('blockchain.tron.escrow_address');
        $this->usdtAddress = config('blockchain.tron.usdt_address');
        $this->platformAddress = config('blockchain.tron.platform_address');
        $this->platformPrivateKey = config('blockchain.tron.platform_private_key');

        // 验证配置
        if (!$this->escrowAddress) {
            Log::warning('TRON托管合约地址未配置');
        }
        if (!$this->platformAddress || !$this->platformPrivateKey) {
            Log::warning('TRON平台钱包未配置');
        }
    }

    /**
     * 锁定USDT到合约
     */
    public function lockUSDT(int $orderId, string $merchantAddress, string $amount, int $orderType): array
    {
        try {
            // TRON USDT是6位精度
            $amountSun = bcmul($amount, '1000000', 0);

            Log::info('TRON锁定USDT', [
                'order_id' => $orderId,
                'merchant' => $merchantAddress,
                'amount' => $amount,
                'amount_sun' => $amountSun,
                'order_type' => $orderType,
            ]);

            // 开发环境使用模拟
            if (config('app.env') === 'local') {
                $txHash = $this->generateMockTxHash();
                
                Log::info('TRON锁定USDT成功（模拟）', [
                    'order_id' => $orderId,
                    'tx_hash' => $txHash,
                ]);

                return [
                    'success' => true,
                    'txHash' => $txHash,
                    'error' => null,
                ];
            }

            // 生产环境真实调用合约
            if (!$this->escrowAddress) {
                throw new \Exception('TRON托管合约地址未配置');
            }

            // 调用合约的 lockUSDT 方法
            $result = $this->callContract('lockUSDT', [
                'orderId' => $orderId,
                'merchant' => $merchantAddress,
                'buyer' => $this->platformAddress, // 临时使用平台地址
                'amount' => $amountSun,
                'orderType' => $orderType,
            ]);

            Log::info('TRON锁定USDT成功', [
                'order_id' => $orderId,
                'tx_hash' => $result['txHash'],
            ]);

            return [
                'success' => true,
                'txHash' => $result['txHash'],
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('TRON锁定USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'txHash' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 释放USDT
     */
    public function releaseUSDT(int $orderId): array
    {
        try {
            Log::info('TRON释放USDT', ['order_id' => $orderId]);

            // 开发环境使用模拟
            if (config('app.env') === 'local') {
                $txHash = $this->generateMockTxHash();
                
                Log::info('TRON释放USDT成功（模拟）', [
                    'order_id' => $orderId,
                    'tx_hash' => $txHash,
                ]);

                return [
                    'success' => true,
                    'txHash' => $txHash,
                    'error' => null,
                ];
            }

            // 生产环境真实调用合约
            if (!$this->escrowAddress) {
                throw new \Exception('TRON托管合约地址未配置');
            }

            // 调用合约的 releaseUSDT 方法
            $result = $this->callContract('releaseUSDT', [
                'orderId' => $orderId,
            ]);

            Log::info('TRON释放USDT成功', [
                'order_id' => $orderId,
                'tx_hash' => $result['txHash'],
            ]);

            return [
                'success' => true,
                'txHash' => $result['txHash'],
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('TRON释放USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'txHash' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * 取消订单
     */
    public function cancelOrder(int $orderId): array
    {
        try {
            Log::info('TRON取消订单', ['order_id' => $orderId]);

            // 开发环境使用模拟
            if (config('app.env') === 'local') {
                $txHash = $this->generateMockTxHash();
                
                Log::info('TRON取消订单成功（模拟）', [
                    'order_id' => $orderId,
                    'tx_hash' => $txHash,
                ]);

                return [
                    'success' => true,
                    'txHash' => $txHash,
                    'error' => null,
                ];
            }

            // 生产环境真实调用合约
            if (!$this->escrowAddress) {
                throw new \Exception('TRON托管合约地址未配置');
            }

            // 调用合约的 cancelOrder 方法
            $result = $this->callContract('cancelOrder', [
                'orderId' => $orderId,
            ]);

            Log::info('TRON取消订单成功', [
                'order_id' => $orderId,
                'tx_hash' => $result['txHash'],
            ]);

            return [
                'success' => true,
                'txHash' => $result['txHash'],
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('TRON取消订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'txHash' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function approveForexToEscrow(string $forexAddress, string $forexPrivateKey, string $amount): array
    {
        Log::info('approveForexToEscrow (V1 stub)', ['amount' => $amount]);
        if (config('app.env') === 'local') {
            return ['success' => true, 'txHash' => $this->generateMockTxHash(), 'error' => null];
        }
        return ['success' => false, 'txHash' => null, 'error' => 'V1 not supported, use TronContractServiceV2'];
    }

    public function depositForexPool(string $forexAddress, string $forexPrivateKey, string $amount): array
    {
        Log::info('depositForexPool (V1 stub)', ['amount' => $amount]);
        if (config('app.env') === 'local') {
            return ['success' => true, 'txHash' => $this->generateMockTxHash(), 'error' => null];
        }
        return ['success' => false, 'txHash' => null, 'error' => 'V1 not supported, use TronContractServiceV2'];
    }

    public function approveUsdtToEscrow(string $amount): array
    {
        Log::info('approveUsdtToEscrow (V1 stub)', ['amount' => $amount]);
        if (config('app.env') === 'local') {
            return ['success' => true, 'txHash' => $this->generateMockTxHash(), 'error' => null];
        }
        return ['success' => false, 'txHash' => null, 'error' => 'V1 not supported, use TronContractServiceV2'];
    }

    public function depositMerchantPool(string $amount): array
    {
        Log::info('depositMerchantPool (V1 stub)', ['amount' => $amount]);
        if (config('app.env') === 'local') {
            return ['success' => true, 'txHash' => $this->generateMockTxHash(), 'error' => null];
        }
        return ['success' => false, 'txHash' => null, 'error' => 'V1 not supported, use TronContractServiceV2'];
    }

    /**
     * 转账USDT
     */
    public function transferUsdt(string $toAddress, string $amount): string
    {
        try {
            // TRON USDT是6位精度
            $amountSun = bcmul($amount, '1000000', 0);

            Log::info('TRON转账USDT', [
                'to' => $toAddress,
                'amount' => $amount,
                'amount_sun' => $amountSun,
            ]);

            // TODO: 实现TRON USDT转账
            if (config('app.env') === 'local') {
                $txHash = $this->generateMockTxHash();
                
                Log::info('TRON转账USDT成功（模拟）', [
                    'to' => $toAddress,
                    'amount' => $amount,
                    'tx_hash' => $txHash,
                ]);

                return $txHash;
            }

            throw new \Exception('TRON转账功能开发中');
        } catch (\Exception $e) {
            Log::error('TRON转账USDT失败', [
                'to' => $toAddress,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public function transferUsdtFrom(string $fromAddress, string $fromPrivateKey, string $toAddress, string $amount): string
    {
        Log::info('transferUsdtFrom (V1 stub)', ['from' => $fromAddress, 'to' => $toAddress, 'amount' => $amount]);
        if (config('app.env') === 'local') {
            return $this->generateMockTxHash();
        }
        throw new \Exception('V1 not supported, use TronContractServiceV2');
    }

    /**
     * 查询USDT余额
     */
    public function getUSDTBalance(string $address): string
    {
        try {
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($address),
                'contract_address' => $this->hexAddress($this->usdtAddress),
                'function_selector' => 'balanceOf(address)',
                'parameter' => $this->encodeParameters(['address'], [$address]),
            ]);

            if (!isset($result['constant_result'][0])) {
                return '0';
            }

            $balance = $this->hexToInt($result['constant_result'][0]);
            return (string)$balance;
        } catch (\Exception $e) {
            Log::error('查询TRON USDT余额失败', [
                'address' => $address,
                'error' => $e->getMessage(),
            ]);
            return '0';
        }
    }

    /**
     * 查询承兑商余额
     */
    public function getMerchantBalance(string $address): array
    {
        try {
            if (!$this->escrowAddress) {
                return [
                    'total' => 0,
                    'locked' => 0,
                    'available' => 0,
                ];
            }

            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'getMerchantBalance(address)',
                'parameter' => $this->encodeParameters(['address'], [$address]),
            ]);

            if (!isset($result['constant_result'][0])) {
                return [
                    'total' => 0,
                    'locked' => 0,
                    'available' => 0,
                ];
            }

            // 解析返回值 (3个uint256)
            $data = $result['constant_result'][0];
            $total = $this->hexToInt(substr($data, 0, 64));
            $locked = $this->hexToInt(substr($data, 64, 64));
            $available = $this->hexToInt(substr($data, 128, 64));

            return [
                'total' => $total,
                'locked' => $locked,
                'available' => $available,
            ];
        } catch (\Exception $e) {
            Log::error('查询TRON承兑商余额失败', [
                'address' => $address,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'total' => 0,
                'locked' => 0,
                'available' => 0,
            ];
        }
    }

    /**
     * 发送HTTP请求到TRON节点
     */
    private function request(string $endpoint, array $data = [])
    {
        $url = $this->apiUrl . $endpoint;
        
        $headers = [
            'Content-Type' => 'application/json',
        ];
        
        if ($this->apiKey) {
            $headers['TRON-PRO-API-KEY'] = $this->apiKey;
        }
        
        $response = Http::withHeaders($headers)
            ->timeout(30)
            ->post($url, $data);
        
        if ($response->failed()) {
            throw new \Exception('TRON API请求失败: ' . $response->body());
        }
        
        return $response->json();
    }

    /**
     * Base58地址转Hex（简化版）
     */
    private function hexAddress(string $base58Address): string
    {
        if (substr($base58Address, 0, 2) === '41') {
            return $base58Address;
        }
        return $base58Address;
    }

    /**
     * 编码参数（简化版）
     */
    private function encodeParameters(array $types, array $values): string
    {
        $encoded = '';
        
        foreach ($types as $index => $type) {
            if ($type === 'address') {
                $address = $values[$index];
                $hex = $this->hexAddress($address);
                $encoded .= str_pad(substr($hex, 2), 64, '0', STR_PAD_LEFT);
            } elseif ($type === 'uint256') {
                $value = $values[$index];
                $encoded .= str_pad(dechex($value), 64, '0', STR_PAD_LEFT);
            }
        }
        
        return $encoded;
    }

    /**
     * Hex转整数
     */
    private function hexToInt(string $hex): int
    {
        return hexdec($hex);
    }

    /**
     * 生成模拟交易哈希（仅用于测试）
     */
    private function generateMockTxHash(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * 调用智能合约方法
     */
    private function callContract(string $method, array $params): array
    {
        try {
            // 构建交易数据
            $functionSelector = $this->getFunctionSelector($method, $params);
            $parameter = $this->encodeContractParameters($method, $params);

            // 触发合约调用
            $transaction = $this->request('/wallet/triggersmartcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => $functionSelector,
                'parameter' => $parameter,
                'fee_limit' => 100000000, // 100 TRX
            ]);

            if (!isset($transaction['transaction'])) {
                throw new \Exception('创建交易失败: ' . json_encode($transaction));
            }

            // 签名交易
            $signedTx = $this->signTransaction($transaction['transaction']);

            // 广播交易
            $result = $this->request('/wallet/broadcasttransaction', $signedTx);

            if (!isset($result['result']) || !$result['result']) {
                throw new \Exception('广播交易失败: ' . ($result['message'] ?? 'Unknown error'));
            }

            $txHash = $result['txid'] ?? '';

            return [
                'success' => true,
                'txHash' => $txHash,
            ];
        } catch (\Exception $e) {
            throw new \Exception('调用合约失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取函数选择器
     */
    private function getFunctionSelector(string $method, array $params): string
    {
        $signatures = [
            'lockUSDT' => 'lockUSDT(uint256,address,address,uint256,uint256)',
            'releaseUSDT' => 'releaseUSDT(uint256)',
            'cancelOrder' => 'cancelOrder(uint256)',
        ];

        return $signatures[$method] ?? $method;
    }

    /**
     * 编码合约参数
     */
    private function encodeContractParameters(string $method, array $params): string
    {
        $encoded = '';

        if ($method === 'lockUSDT') {
            // lockUSDT(uint256 orderId, address merchant, address buyer, uint256 amount, uint256 orderType)
            $encoded .= str_pad(dechex($params['orderId']), 64, '0', STR_PAD_LEFT);
            $encoded .= str_pad($this->addressToHex($params['merchant']), 64, '0', STR_PAD_LEFT);
            $encoded .= str_pad($this->addressToHex($params['buyer']), 64, '0', STR_PAD_LEFT);
            $encoded .= str_pad(dechex($params['amount']), 64, '0', STR_PAD_LEFT);
            $encoded .= str_pad(dechex($params['orderType']), 64, '0', STR_PAD_LEFT);
        } elseif ($method === 'releaseUSDT' || $method === 'cancelOrder') {
            // releaseUSDT(uint256 orderId) 或 cancelOrder(uint256 orderId)
            $encoded .= str_pad(dechex($params['orderId']), 64, '0', STR_PAD_LEFT);
        }

        return $encoded;
    }

    /**
     * 地址转Hex（去掉41前缀）
     */
    private function addressToHex(string $address): string
    {
        // TRON地址转换逻辑（简化版）
        // 实际应该使用 base58 解码
        if (strlen($address) === 34 && substr($address, 0, 1) === 'T') {
            // 这里需要 base58 解码，暂时返回占位符
            // 生产环境需要使用 iexbase/tron-api 库
            return str_repeat('0', 40);
        }
        return $address;
    }

    /**
     * 签名交易
     */
    private function signTransaction(array $transaction): array
    {
        // 这里需要使用私钥签名交易
        // 生产环境需要使用 iexbase/tron-api 库或 elliptic curve 库
        
        // 临时实现：返回未签名的交易（会失败）
        // TODO: 实现真实的签名逻辑
        
        throw new \Exception('交易签名功能需要安装 iexbase/tron-api 库，请执行: composer require iexbase/tron-api');
    }
}
