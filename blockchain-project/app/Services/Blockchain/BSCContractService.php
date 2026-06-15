<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

/**
 * BSC智能合约服务
 * 用于与部署在BSC上的USDTEscrow合约交互
 */
class BSCContractService implements BlockchainServiceInterface
{
    private $rpcUrl;
    private $chainId;
    private $contractAddress;
    private $platformWallet;
    private $privateKey;
    private $gasPrice;
    private $gasLimit;

    public function __construct()
    {
        $this->rpcUrl = env('BSC_RPC_URL', 'https://bsc-dataseed1.binance.org');
        $this->chainId = env('BSC_CHAIN_ID', 56);
        $this->contractAddress = env('BSC_ESCROW_ADDRESS');
        $this->platformWallet = env('PLATFORM_WALLET_ADDRESS');
        $this->privateKey = env('PLATFORM_WALLET_PRIVATE_KEY');
        $this->gasPrice = env('BSC_GAS_PRICE', '5000000000'); // 5 Gwei
        $this->gasLimit = env('BSC_GAS_LIMIT', '300000');
    }

    /**
     * 锁定USDT到合约
     * 
     * @param int $orderId 订单ID
     * @param string $merchantWallet 承兑商钱包地址
     * @param string $usdtAmount USDT数量（wei单位）
     * @param string $cnyAmount CNY金额（wei单位）
     * @param int $orderType 订单类型 0=买入 1=卖出
     * @return array ['success' => bool, 'txHash' => string, 'error' => string]
     */
    public function lockUSDT(
        int $orderId,
        string $merchantWallet,
        string $usdtAmount,
        string $cnyAmount,
        int $orderType
    ): array {
        try {
            // 构建交易数据
            $functionSignature = 'lockUSDT(uint256,address,uint256,uint256,uint8)';
            $data = $this->encodeFunctionCall($functionSignature, [
                $orderId,
                $merchantWallet,
                $usdtAmount,
                $cnyAmount,
                $orderType
            ]);

            // 发送交易
            $txHash = $this->sendTransaction($data);

            Log::info('USDT锁定成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return [
                'success' => true,
                'txHash' => $txHash,
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('USDT锁定失败', [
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
     * 确认付款（更新订单状态为PAID）
     * 
     * @param int $orderId 订单ID
     * @return array
     */
    public function confirmPaid(int $orderId): array
    {
        try {
            $functionSignature = 'confirmPaid(uint256)';
            $data = $this->encodeFunctionCall($functionSignature, [$orderId]);
            $txHash = $this->sendTransaction($data);

            Log::info('确认付款成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return [
                'success' => true,
                'txHash' => $txHash,
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('确认付款失败', [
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
     * 释放USDT（管理员审核通过后）
     * 
     * @param int $orderId 订单ID
     * @return array
     */
    public function releaseUSDT(int $orderId): array
    {
        try {
            $functionSignature = 'releaseUSDT(uint256)';
            $data = $this->encodeFunctionCall($functionSignature, [$orderId]);
            $txHash = $this->sendTransaction($data);

            Log::info('USDT释放成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return [
                'success' => true,
                'txHash' => $txHash,
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('USDT释放失败', [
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
     * 取消订单（退回USDT）
     * 
     * @param int $orderId 订单ID
     * @return array
     */
    public function cancelOrder(int $orderId): array
    {
        try {
            $functionSignature = 'cancelOrder(uint256)';
            $data = $this->encodeFunctionCall($functionSignature, [$orderId]);
            $txHash = $this->sendTransaction($data);

            Log::info('订单取消成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return [
                'success' => true,
                'txHash' => $txHash,
                'error' => null,
            ];
        } catch (\Exception $e) {
            Log::error('订单取消失败', [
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
     * 查询订单信息
     * 
     * @param int $orderId 订单ID
     * @return array|null
     */
    public function getOrder(int $orderId): ?array
    {
        try {
            $functionSignature = 'getOrder(uint256)';
            $data = $this->encodeFunctionCall($functionSignature, [$orderId]);
            
            $result = $this->call($data);
            
            // 解析返回数据
            // TODO: 实现ABI解码
            
            return $result;
        } catch (\Exception $e) {
            Log::error('查询订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * 转账USDT
     * 
     * @param string $toAddress 接收地址
     * @param string $amount USDT数量
     * @return string 交易哈希
     */
    public function transferUsdt(string $toAddress, string $amount): string
    {
        // TODO: 实现BSC USDT转账
        throw new \Exception('BSC转账功能未实现');
    }

    /**
     * 查询USDT余额
     */
    public function getUSDTBalance(string $address): string
    {
        return $this->getContractBalance();
    }

    /**
     * 查询承兑商余额
     */
    public function getMerchantBalance(string $address): array
    {
        // TODO: 实现BSC承兑商余额查询
        return [
            'total' => 0,
            'locked' => 0,
            'available' => 0,
        ];
    }

    /**
     * 查询合约USDT余额
     * 
     * @return string|null
     */
    public function getContractBalance(): ?string
    {
        try {
            $functionSignature = 'getContractBalance()';
            $data = $this->encodeFunctionCall($functionSignature, []);
            
            $result = $this->call($data);
            
            return $result;
        } catch (\Exception $e) {
            Log::error('查询合约余额失败', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * 编码函数调用
     * 
     * @param string $signature 函数签名
     * @param array $params 参数
     * @return string
     */
    private function encodeFunctionCall(string $signature, array $params): string
    {
        // 计算函数选择器（前4字节的keccak256哈希）
        $selector = substr(hash('sha3-256', $signature), 0, 8);
        
        // 编码参数
        $encodedParams = '';
        foreach ($params as $param) {
            if (is_int($param)) {
                // uint256
                $encodedParams .= str_pad(dechex($param), 64, '0', STR_PAD_LEFT);
            } elseif (is_string($param) && strpos($param, '0x') === 0) {
                // address
                $encodedParams .= str_pad(substr($param, 2), 64, '0', STR_PAD_LEFT);
            } else {
                // string (需要更复杂的编码)
                $encodedParams .= str_pad(bin2hex($param), 64, '0', STR_PAD_LEFT);
            }
        }
        
        return '0x' . $selector . $encodedParams;
    }

    /**
     * 发送交易
     * 
     * @param string $data 交易数据
     * @return string 交易哈希
     */
    private function sendTransaction(string $data): string
    {
        // 获取nonce
        $nonce = $this->getNonce($this->platformWallet);
        
        // 构建交易
        $transaction = [
            'from' => $this->platformWallet,
            'to' => $this->contractAddress,
            'gas' => '0x' . dechex($this->gasLimit),
            'gasPrice' => '0x' . dechex($this->gasPrice),
            'value' => '0x0',
            'data' => $data,
            'nonce' => '0x' . dechex($nonce),
            'chainId' => $this->chainId,
        ];
        
        // 签名交易
        // TODO: 实现交易签名（需要使用web3.php或其他库）
        
        // 发送交易
        $response = $this->rpcCall('eth_sendRawTransaction', [$signedTx]);
        
        return $response['result'];
    }

    /**
     * 调用合约（只读）
     * 
     * @param string $data 调用数据
     * @return mixed
     */
    private function call(string $data)
    {
        $response = $this->rpcCall('eth_call', [
            [
                'to' => $this->contractAddress,
                'data' => $data,
            ],
            'latest'
        ]);
        
        return $response['result'];
    }

    /**
     * 获取账户nonce
     * 
     * @param string $address 地址
     * @return int
     */
    private function getNonce(string $address): int
    {
        $response = $this->rpcCall('eth_getTransactionCount', [$address, 'latest']);
        return hexdec($response['result']);
    }

    /**
     * RPC调用
     * 
     * @param string $method 方法名
     * @param array $params 参数
     * @return array
     */
    private function rpcCall(string $method, array $params): array
    {
        $response = Http::post($this->rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => $method,
            'params' => $params,
            'id' => 1,
        ]);
        
        if (!$response->successful()) {
            throw new \Exception('RPC调用失败: ' . $response->body());
        }
        
        $result = $response->json();
        
        if (isset($result['error'])) {
            throw new \Exception('RPC错误: ' . $result['error']['message']);
        }
        
        return $result;
    }

    /**
     * 将USDT金额转换为wei单位
     * 
     * @param float $amount USDT金额
     * @return string wei单位的字符串
     */
    public static function toWei(float $amount): string
    {
        // USDT使用18位小数
        return bcmul((string)$amount, '1000000000000000000', 0);
    }

    /**
     * 将wei单位转换为USDT金额
     * 
     * @param string $wei wei单位
     * @return float USDT金额
     */
    public static function fromWei(string $wei): float
    {
        return (float)bcdiv($wei, '1000000000000000000', 18);
    }
}
