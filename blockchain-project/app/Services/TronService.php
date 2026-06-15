<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use GuzzleHttp\Client;

class TronService
{
    private $apiUrl;
    private $apiKey;
    private $escrowAddress;
    private $usdtAddress;
    private $platformAddress;
    private $platformPrivateKey;
    private $httpClient;

    public function __construct()
    {
        $this->apiUrl = config('blockchain.tron.api_url');
        $this->apiKey = config('blockchain.tron.api_key');
        $this->escrowAddress = config('blockchain.tron.escrow_address');
        $this->usdtAddress = config('blockchain.tron.usdt_address');
        $this->platformAddress = config('blockchain.tron.platform_address');
        $this->platformPrivateKey = config('blockchain.tron.platform_private_key');
        $this->httpClient = new Client(['timeout' => 30, 'verify' => false]);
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
            $response = $this->httpClient->post($url, [
                'headers' => $headers,
                'json' => $data,
            ]);

            $body = (string)$response->getBody();
            return json_decode($body, true);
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
     * Base58Check地址转Hex（本地计算）
     */
    private function hexAddress(string $address): string
    {
        if (substr($address, 0, 2) === '41' && strlen($address) === 42 && ctype_xdigit($address)) {
            return $address;
        }

        if (substr($address, 0, 1) !== 'T') {
            return $address;
        }

        $decoded = self::base58Decode($address);
        if ($decoded === false || strlen($decoded) < 25) {
            return $address;
        }

        return bin2hex(substr($decoded, 0, 21));
    }

    /**
     * Base58解码
     */
    private static function base58Decode(string $base58)
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $base = strlen($alphabet);

        $num = gmp_init(0);
        for ($i = 0; $i < strlen($base58); $i++) {
            $pos = strpos($alphabet, $base58[$i]);
            if ($pos === false) return false;
            $num = gmp_add(gmp_mul($num, $base), $pos);
        }

        $hex = gmp_strval($num, 16);
        if (strlen($hex) % 2 !== 0) {
            $hex = '0' . $hex;
        }

        $bytes = hex2bin($hex);

        for ($i = 0; $i < strlen($base58); $i++) {
            if ($base58[$i] !== '1') break;
            $bytes = "\x00" . $bytes;
        }

        return $bytes;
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

    // 注意：lockUSDT, releaseUSDT, cancelOrder 等方法需要签名交易
    // 这些方法暂时保留原样，或者返回提示信息
    // 因为签名需要额外的加密库支持
    
    public function lockUSDT(int $orderId, string $merchantAddress, string $usdtAmount, int $orderType): string
    {
        throw new \Exception('此功能需要在前端通过TronLink完成');
    }

    public function releaseUSDT(int $orderId, string $recipientAddress): string
    {
        throw new \Exception('此功能需要在前端通过TronLink完成');
    }

    public function cancelOrder(int $orderId): string
    {
        throw new \Exception('此功能需要在前端通过TronLink完成');
    }

    public function getOrder(int $orderId): array
    {
        throw new \Exception('此功能暂未实现');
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
            $headers = [
                'Content-Type' => 'application/json',
                'TRON-PRO-API-KEY' => $this->apiKey ?? '',
            ];

            $httpResponse = $this->httpClient->post($url, [
                'headers' => $headers,
                'json' => ['value' => $txHash],
            ]);

            $statusCode = $httpResponse->getStatusCode();
            if ($statusCode >= 400) {
                return [
                    'valid' => false,
                    'message' => '无法查询交易信息',
                    'data' => null,
                ];
            }

            $transaction = json_decode((string)$httpResponse->getBody(), true);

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
     * Hex地址转Base58Check地址（本地计算，不依赖API）
     */
    private function hexToBase58(string $hexAddress): string
    {
        $hexAddress = ltrim($hexAddress, '0x');

        if (strlen($hexAddress) < 42 || !ctype_xdigit($hexAddress)) {
            return $hexAddress;
        }

        $addressBytes = hex2bin($hexAddress);
        if ($addressBytes === false) {
            return $hexAddress;
        }

        $hash0 = hash('sha256', $addressBytes, true);
        $hash1 = hash('sha256', $hash0, true);
        $checksum = substr($hash1, 0, 4);

        return self::base58Encode($addressBytes . $checksum);
    }

    /**
     * Base58编码
     */
    private static function base58Encode(string $data): string
    {
        $alphabet = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
        $base = strlen($alphabet);

        $hex = bin2hex($data);
        $num = gmp_init($hex, 16);

        $encoded = '';
        while (gmp_cmp($num, 0) > 0) {
            list($num, $rem) = gmp_div_qr($num, $base);
            $encoded = $alphabet[gmp_intval($rem)] . $encoded;
        }

        for ($i = 0; $i < strlen($data); $i++) {
            if ($data[$i] !== "\x00") break;
            $encoded = '1' . $encoded;
        }

        return $encoded;
    }
}
