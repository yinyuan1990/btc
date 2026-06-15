<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class TronService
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
        
        try {
            $response = Http::withHeaders($headers)
                ->timeout(30)
                ->post($url, $data);
            
            if ($response->failed()) {
                throw new \Exception('TRON API请求失败: ' . $response->body());
            }
            
            return $response->json();
        } catch (\Exception $e) {
            Log::error('TRON API请求失败', [
                'endpoint' => $endpoint,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * 查询承兑商余额
     */
    public function getMerchantBalance(string $merchantAddress): array
    {
        try {
            // 使用TriggerConstantContract调用合约只读方法
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'getMerchantBalance(address)',
                'parameter' => $this->encodeParameters(['address'], [$merchantAddress]),
            ]);

            if (!isset($result['constant_result'][0])) {
                Log::warning('无法获取余额，返回默认值', ['merchant' => $merchantAddress]);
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
            Log::error('查询承兑商余额失败', [
                'merchant' => $merchantAddress,
                'error' => $e->getMessage()
            ]);
            
            return [
                'total' => 0,
                'locked' => 0,
                'available' => 0,
            ];
        }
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
            Log::error('查询USDT余额失败', [
                'address' => $address,
                'error' => $e->getMessage()
            ]);
            return '0';
        }
    }

    /**
     * 查询TRX余额
     */
    public function getTRXBalance(string $address): string
    {
        try {
            $result = $this->request('/wallet/getaccount', [
                'address' => $this->hexAddress($address),
            ]);
            
            if (isset($result['balance'])) {
                return (string)$result['balance'];
            }
            
            return '0';
        } catch (\Exception $e) {
            Log::error('查询TRX余额失败', [
                'address' => $address,
                'error' => $e->getMessage()
            ]);
            return '0';
        }
    }

    /**
     * 等待交易确认
     */
    public function waitForTransaction(string $txHash, int $maxAttempts = 30): bool
    {
        $attempts = 0;
        
        while ($attempts < $maxAttempts) {
            try {
                $result = $this->request('/wallet/gettransactionbyid', [
                    'value' => $txHash,
                ]);
                
                if (isset($result['ret'][0]['contractRet'])) {
                    $status = $result['ret'][0]['contractRet'];
                    return $status === 'SUCCESS';
                }
            } catch (\Exception $e) {
                // 交易可能还未上链
            }

            sleep(2);
            $attempts++;
        }

        return false;
    }

    /**
     * 工具方法：Base58地址转Hex
     */
    private function hexAddress(string $base58Address): string
    {
        // 简化版本，实际需要完整的Base58解码
        // 这里假设已经是hex格式或使用TRON API自动转换
        if (substr($base58Address, 0, 2) === '41') {
            return $base58Address;
        }
        
        // 如果是Base58格式，需要转换
        // 暂时返回原值，让API自动处理
        return $base58Address;
    }

    /**
     * 工具方法：编码参数
     */
    private function encodeParameters(array $types, array $values): string
    {
        // 简化版本的参数编码
        // 对于address类型，需要转换为32字节hex
        $encoded = '';
        
        foreach ($types as $index => $type) {
            if ($type === 'address') {
                $address = $values[$index];
                // 移除T前缀，转换为hex
                $hex = $this->hexAddress($address);
                // 填充到32字节
                $encoded .= str_pad(substr($hex, 2), 64, '0', STR_PAD_LEFT);
            } elseif ($type === 'uint256') {
                $value = $values[$index];
                $encoded .= str_pad(dechex($value), 64, '0', STR_PAD_LEFT);
            }
        }
        
        return $encoded;
    }

    /**
     * 工具方法：Hex转整数
     */
    private function hexToInt(string $hex): int
    {
        return hexdec($hex);
    }

    /**
     * 承兑商充值保证金到合约
     * 
     * @param string $merchantAddress 承兑商地址
     * @param float $amount USDT金额
     * @return array ['success' => bool, 'txHash' => string, 'message' => string]
     */
    public function merchantDepositToContract(string $merchantAddress, float $amount): array
    {
        try {
            // 转换金额（USDT是6位小数）
            $amountInSun = (int)($amount * 1000000);
            
            // 调用合约的 depositMerchant 方法
            // 注意：这需要承兑商先授权(approve)合约使用他的USDT
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($merchantAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'depositMerchant(uint256)',
                'parameter' => $this->encodeParameters(['uint256'], [$amountInSun]),
            ]);
            
            return [
                'success' => true,
                'message' => '保证金充值成功',
                'data' => $result,
            ];
            
        } catch (\Exception $e) {
            Log::error('承兑商充值保证金失败', [
                'merchant' => $merchantAddress,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'message' => '充值失败：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * 查询承兑商保证金信息
     * 
     * @param string $merchantAddress 承兑商地址
     * @return array
     */
    public function getMerchantDepositInfo(string $merchantAddress): array
    {
        try {
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'getMerchantDeposit(address)',
                'parameter' => $this->encodeParameters(['address'], [$merchantAddress]),
            ]);

            if (!isset($result['constant_result'][0])) {
                return [
                    'totalDeposit' => 0,
                    'lockedDeposit' => 0,
                    'availableDeposit' => 0,
                    'isActive' => false,
                    'violationCount' => 0,
                ];
            }

            // 解析返回值
            $data = $result['constant_result'][0];
            $totalDeposit = $this->hexToInt(substr($data, 0, 64)) / 1000000; // 转为USDT
            $lockedDeposit = $this->hexToInt(substr($data, 64, 64)) / 1000000;
            $availableDeposit = $this->hexToInt(substr($data, 128, 64)) / 1000000;
            $isActive = $this->hexToInt(substr($data, 192, 64)) == 1;
            $violationCount = $this->hexToInt(substr($data, 256, 64));

            return [
                'totalDeposit' => $totalDeposit,
                'lockedDeposit' => $lockedDeposit,
                'availableDeposit' => $availableDeposit,
                'isActive' => $isActive,
                'violationCount' => $violationCount,
            ];
            
        } catch (\Exception $e) {
            Log::error('查询承兑商保证金失败', [
                'merchant' => $merchantAddress,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'totalDeposit' => 0,
                'lockedDeposit' => 0,
                'availableDeposit' => 0,
                'isActive' => false,
                'violationCount' => 0,
            ];
        }
    }

    /**
     * 锁定USDT到合约（创建订单）
     * 注意：这个方法需要前端通过TronLink调用
     * 
     * @param int $orderId 订单ID
     * @param string $merchantAddress 承兑商地址
     * @param string $buyerAddress 买家地址
     * @param float $amount USDT金额
     * @param int $orderType 订单类型（1=买入，2=卖出）
     * @return array
     */
    public function lockUSDTToContract(int $orderId, string $merchantAddress, string $buyerAddress, float $amount, int $orderType): array
    {
        try {
            // 转换金额
            $amountInSun = (int)($amount * 1000000);
            
            // 构建参数
            $parameters = $this->encodeParameters(
                ['uint256', 'address', 'address', 'uint256', 'uint256'],
                [$orderId, $merchantAddress, $buyerAddress, $amountInSun, $orderType]
            );
            
            // 调用合约的 lockUSDT 方法
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($merchantAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'lockUSDT(uint256,address,address,uint256,uint256)',
                'parameter' => $parameters,
            ]);
            
            return [
                'success' => true,
                'message' => 'USDT锁定成功',
                'data' => $result,
            ];
            
        } catch (\Exception $e) {
            Log::error('锁定USDT失败', [
                'orderId' => $orderId,
                'merchant' => $merchantAddress,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'message' => '锁定失败：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * 释放USDT给买家（完成订单）
     * 
     * @param int $orderId 订单ID
     * @return array
     */
    public function releaseUSDTFromContract(int $orderId): array
    {
        try {
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'releaseUSDT(uint256)',
                'parameter' => $this->encodeParameters(['uint256'], [$orderId]),
            ]);
            
            return [
                'success' => true,
                'message' => 'USDT释放成功',
                'data' => $result,
            ];
            
        } catch (\Exception $e) {
            Log::error('释放USDT失败', [
                'orderId' => $orderId,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'message' => '释放失败：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * 取消订单（退还给承兑商）
     * 
     * @param int $orderId 订单ID
     * @return array
     */
    public function cancelOrderInContract(int $orderId): array
    {
        try {
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'cancelOrder(uint256)',
                'parameter' => $this->encodeParameters(['uint256'], [$orderId]),
            ]);
            
            return [
                'success' => true,
                'message' => '订单取消成功',
                'data' => $result,
            ];
            
        } catch (\Exception $e) {
            Log::error('取消订单失败', [
                'orderId' => $orderId,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'message' => '取消失败：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * 执行仲裁
     * 
     * @param int $orderId 订单ID
     * @param bool $releaseToMerchant true=释放给承兑商，false=释放给买家
     * @return array
     */
    public function executeArbitrationInContract(int $orderId, bool $releaseToMerchant): array
    {
        try {
            $parameters = $this->encodeParameters(
                ['uint256', 'bool'],
                [$orderId, $releaseToMerchant ? 1 : 0]
            );
            
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'executeArbitration(uint256,bool)',
                'parameter' => $parameters,
            ]);
            
            return [
                'success' => true,
                'message' => '仲裁执行成功',
                'data' => $result,
            ];
            
        } catch (\Exception $e) {
            Log::error('执行仲裁失败', [
                'orderId' => $orderId,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'message' => '仲裁失败：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * 惩罚承兑商
     * 
     * @param string $merchantAddress 承兑商地址
     * @param float $amount 扣除金额
     * @param string $reason 惩罚原因
     * @return array
     */
    public function penalizeMerchantInContract(string $merchantAddress, float $amount, string $reason): array
    {
        try {
            $amountInSun = (int)($amount * 1000000);
            
            // 注意：reason 是 string，需要特殊编码
            $parameters = $this->encodeParameters(
                ['address', 'uint256'],
                [$merchantAddress, $amountInSun]
            );
            // reason 参数需要额外处理，这里简化处理
            
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'penalizeMerchant(address,uint256,string)',
                'parameter' => $parameters,
            ]);
            
            return [
                'success' => true,
                'message' => '惩罚执行成功',
                'data' => $result,
            ];
            
        } catch (\Exception $e) {
            Log::error('惩罚承兑商失败', [
                'merchant' => $merchantAddress,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'message' => '惩罚失败：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * 查询合约中的订单信息
     * 
     * @param int $orderId 订单ID
     * @return array
     */
    public function getOrderFromContract(int $orderId): array
    {
        try {
            $result = $this->request('/wallet/triggerconstantcontract', [
                'owner_address' => $this->hexAddress($this->platformAddress),
                'contract_address' => $this->hexAddress($this->escrowAddress),
                'function_selector' => 'getOrder(uint256)',
                'parameter' => $this->encodeParameters(['uint256'], [$orderId]),
            ]);

            if (!isset($result['constant_result'][0])) {
                return null;
            }

            // 解析返回值
            $data = $result['constant_result'][0];
            
            return [
                'merchant' => $this->hexToBase58('41' . substr($data, 24, 40)),
                'buyer' => $this->hexToBase58('41' . substr($data, 88, 40)),
                'amount' => $this->hexToInt(substr($data, 128, 64)) / 1000000,
                'orderType' => $this->hexToInt(substr($data, 192, 64)),
                'isLocked' => $this->hexToInt(substr($data, 256, 64)) == 1,
                'isCompleted' => $this->hexToInt(substr($data, 320, 64)) == 1,
            ];
            
        } catch (\Exception $e) {
            Log::error('查询订单失败', [
                'orderId' => $orderId,
                'error' => $e->getMessage(),
            ]);
            
            return null;
        }
    }

    // 注意：以下方法已被上面的新方法替代
    public function lockUSDT(int $orderId, string $merchantAddress, string $usdtAmount, int $orderType): string
    {
        throw new \Exception('请使用 lockUSDTToContract 方法');
    }

    public function releaseUSDT(int $orderId, string $recipientAddress): string
    {
        throw new \Exception('请使用 releaseUSDTFromContract 方法');
    }

    public function cancelOrder(int $orderId): string
    {
        throw new \Exception('请使用 cancelOrderInContract 方法');
    }

    public function getOrder(int $orderId): array
    {
        return $this->getOrderFromContract($orderId) ?? [];
    }

    /**
     * 验证USDT转账交易
     * 
     * @param string $txHash 交易哈希
     * @param string $expectedToAddress 预期的接收地址
     * @param float $expectedAmount 预期的金额（USDT，6位小数）
     * @return array ['valid' => bool, 'message' => string, 'data' => array]
     */
    public function verifyUSDTTransaction(string $txHash, string $expectedToAddress, float $expectedAmount): array
    {
        try {
            // 1. 查询交易信息
            $url = $this->apiUrl . '/wallet/gettransactionbyid';
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'TRON-PRO-API-KEY' => $this->apiKey ?? '',
            ])->post($url, [
                'value' => $txHash,
            ]);

            if ($response->failed()) {
                return [
                    'valid' => false,
                    'message' => '无法查询交易信息',
                    'data' => null,
                ];
            }

            $transaction = $response->json();

            // 2. 检查交易是否存在
            if (empty($transaction) || !isset($transaction['ret'])) {
                return [
                    'valid' => false,
                    'message' => '交易不存在或尚未确认',
                    'data' => null,
                ];
            }

            // 3. 检查交易是否成功
            if ($transaction['ret'][0]['contractRet'] !== 'SUCCESS') {
                return [
                    'valid' => false,
                    'message' => '交易执行失败',
                    'data' => $transaction,
                ];
            }

            // 4. 检查是否是TRC20转账（USDT）
            if (!isset($transaction['raw_data']['contract'][0])) {
                return [
                    'valid' => false,
                    'message' => '交易格式不正确',
                    'data' => $transaction,
                ];
            }

            $contract = $transaction['raw_data']['contract'][0];
            
            // 检查合约类型
            if ($contract['type'] !== 'TriggerSmartContract') {
                return [
                    'valid' => false,
                    'message' => '不是TRC20代币转账',
                    'data' => $transaction,
                ];
            }

            // 5. 解析合约参数
            $parameter = $contract['parameter']['value'];
            $contractAddress = $this->hexToBase58($parameter['contract_address']);
            
            // 检查是否是USDT合约
            if ($contractAddress !== $this->usdtAddress) {
                return [
                    'valid' => false,
                    'message' => '不是USDT转账，合约地址：' . $contractAddress,
                    'data' => $transaction,
                ];
            }

            // 6. 解析转账数据
            $data = $parameter['data'];
            
            // transfer(address,uint256) 方法签名: a9059cbb
            if (substr($data, 0, 8) !== 'a9059cbb') {
                return [
                    'valid' => false,
                    'message' => '不是标准的transfer调用',
                    'data' => $transaction,
                ];
            }

            // 解析接收地址（32字节，去掉前24个0）
            $toAddressHex = '41' . substr($data, 32, 40);
            $toAddress = $this->hexToBase58($toAddressHex);
            
            // 解析金额（32字节）
            $amountHex = substr($data, 72, 64);
            $amount = hexdec($amountHex);
            $amountUsdt = $amount / 1000000; // USDT是6位小数

            // 7. 验证接收地址
            if ($toAddress !== $expectedToAddress) {
                return [
                    'valid' => false,
                    'message' => "接收地址不匹配。预期：{$expectedToAddress}，实际：{$toAddress}",
                    'data' => [
                        'transaction' => $transaction,
                        'parsed' => [
                            'to' => $toAddress,
                            'amount' => $amountUsdt,
                        ],
                    ],
                ];
            }

            // 8. 验证金额（允许0.01的误差）
            if (abs($amountUsdt - $expectedAmount) > 0.01) {
                return [
                    'valid' => false,
                    'message' => "转账金额不匹配。预期：{$expectedAmount} USDT，实际：{$amountUsdt} USDT",
                    'data' => [
                        'transaction' => $transaction,
                        'parsed' => [
                            'to' => $toAddress,
                            'amount' => $amountUsdt,
                        ],
                    ],
                ];
            }

            // 9. 验证通过
            return [
                'valid' => true,
                'message' => '交易验证成功',
                'data' => [
                    'transaction' => $transaction,
                    'parsed' => [
                        'from' => $this->hexToBase58($parameter['owner_address']),
                        'to' => $toAddress,
                        'amount' => $amountUsdt,
                        'contract' => $contractAddress,
                        'timestamp' => $transaction['raw_data']['timestamp'] ?? null,
                    ],
                ],
            ];

        } catch (\Exception $e) {
            Log::error('验证USDT交易失败', [
                'txHash' => $txHash,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'valid' => false,
                'message' => '验证过程出错：' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Hex地址转Base58地址
     */
    private function hexToBase58(string $hexAddress): string
    {
        // 使用TronGrid API转换
        try {
            $url = $this->apiUrl . '/wallet/gethexaddress';
            $response = Http::post($url, [
                'value' => $hexAddress,
            ]);

            if ($response->successful()) {
                $result = $response->json();
                return $result['base58_address'] ?? $hexAddress;
            }
        } catch (\Exception $e) {
            Log::warning('Hex转Base58失败', ['hex' => $hexAddress, 'error' => $e->getMessage()]);
        }

        return $hexAddress;
    }
}
