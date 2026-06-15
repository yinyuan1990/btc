<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

/**
 * 智能合约服务
 * 负责与BSC链上的USDTEscrow合约交互
 */
class ContractService
{
    protected $contractAddress;
    protected $platformWallet;
    protected $privateKey;
    protected $rpcUrl;
    protected $chainId;
    protected $web3;

    public function __construct()
    {
        $this->contractAddress = env('ESCROW_CONTRACT_ADDRESS');
        $this->platformWallet = env('PLATFORM_WALLET_ADDRESS');
        $this->privateKey = env('PLATFORM_WALLET_PRIVATE_KEY');
        $this->rpcUrl = env('BSC_RPC_URL', 'https://bsc-dataseed.binance.org/');
        $this->chainId = env('BSC_CHAIN_ID', 56);

        if (!$this->contractAddress || !$this->platformWallet || !$this->privateKey) {
            throw new \Exception('智能合约配置不完整，请检查.env文件');
        }
    }

    /**
     * 锁定USDT到合约（创建订单时调用）
     * 
     * @param int $orderId 订单ID
     * @param string $merchantWallet 承兑商钱包地址
     * @param string $usdtAmount USDT数量（例如：100.50）
     * @param int $orderType 订单类型 1=买入 2=卖出
     * @return string 交易哈希
     */
    public function lockUSDT($orderId, $merchantWallet, $usdtAmount, $orderType)
    {
        try {
            // BSC链USDT使用18位小数（不是6位）
            $amount = $this->toWei($usdtAmount, 18);

            // 构建交易数据
            $data = $this->encodeFunction(
                'lockUSDT',
                ['uint256', 'address', 'uint256', 'uint8'],
                [$orderId, $merchantWallet, $amount, $orderType]
            );

            // 发送交易
            $txHash = $this->sendTransaction($data);

            Log::info('智能合约锁定USDT成功', [
                'order_id' => $orderId,
                'merchant_wallet' => $merchantWallet,
                'amount' => $usdtAmount,
                'order_type' => $orderType,
                'tx_hash' => $txHash,
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('智能合约锁定USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 释放USDT（订单完成时调用）
     * 
     * @param int $orderId 订单ID
     * @return string 交易哈希
     */
    public function releaseUSDT($orderId)
    {
        try {
            $data = $this->encodeFunction(
                'releaseUSDT',
                ['uint256'],
                [$orderId]
            );

            $txHash = $this->sendTransaction($data);

            Log::info('智能合约释放USDT成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('智能合约释放USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 释放USDT并分配（支持资金分配）
     * 
     * @param int $orderId 订单ID
     * @param array $distribution 分配明细
     * @return string 主交易哈希
     */
    public function releaseUSDTWithDistribution($orderId, array $distribution)
    {
        try {
            // 方案1：如果智能合约支持分配，直接调用合约分配方法
            // 这里先实现方案2：先释放到平台钱包，然后分别转账
            
            // 步骤1：先释放USDT到平台钱包
            $releaseTxHash = $this->releaseUSDT($orderId);
            
            // 步骤2：从平台钱包分别转账到各个地址
            $bscService = app(\App\Services\Blockchain\BscService::class);
            $transferHashes = [];
            
            // 转账给会员
            if (!empty($distribution['member_wallet']) && 
                !empty($distribution['member_usdt']) && 
                bccomp($distribution['member_usdt'], '0', 18) > 0) {
                try {
                    $txHash = $bscService->transferUsdt(
                        $distribution['member_wallet'],
                        $distribution['member_usdt']
                    );
                    $transferHashes['member'] = $txHash;
                    Log::info('会员USDT转账成功', [
                        'order_id' => $orderId,
                        'wallet' => $distribution['member_wallet'],
                        'amount' => $distribution['member_usdt'],
                        'tx_hash' => $txHash,
                    ]);
                } catch (\Exception $e) {
                    Log::error('会员USDT转账失败', [
                        'order_id' => $orderId,
                        'error' => $e->getMessage(),
                    ]);
                    // 继续执行其他转账
                }
            }
            
            // 转账给承兑商（利润）
            if (!empty($distribution['merchant_wallet']) && 
                !empty($distribution['merchant_profit_usdt']) && 
                bccomp($distribution['merchant_profit_usdt'], '0', 18) > 0) {
                try {
                    $txHash = $bscService->transferUsdt(
                        $distribution['merchant_wallet'],
                        $distribution['merchant_profit_usdt']
                    );
                    $transferHashes['merchant'] = $txHash;
                    Log::info('承兑商利润USDT转账成功', [
                        'order_id' => $orderId,
                        'wallet' => $distribution['merchant_wallet'],
                        'amount' => $distribution['merchant_profit_usdt'],
                        'tx_hash' => $txHash,
                    ]);
                } catch (\Exception $e) {
                    Log::error('承兑商利润USDT转账失败', [
                        'order_id' => $orderId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            
            // 平台手续费保留在平台钱包（不需要转账）
            
            Log::info('智能合约释放并分配USDT完成', [
                'order_id' => $orderId,
                'release_tx_hash' => $releaseTxHash,
                'transfer_hashes' => $transferHashes,
                'distribution' => $distribution,
            ]);

            return $releaseTxHash;
        } catch (\Exception $e) {
            Log::error('智能合约释放并分配USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 取消订单（退回USDT）
     * 
     * @param int $orderId 订单ID
     * @return string 交易哈希
     */
    public function cancelOrder($orderId)
    {
        try {
            $data = $this->encodeFunction(
                'cancelOrder',
                ['uint256'],
                [$orderId]
            );

            $txHash = $this->sendTransaction($data);

            Log::info('智能合约取消订单成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('智能合约取消订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 发起仲裁
     * 
     * @param int $orderId 订单ID
     * @return string 交易哈希
     */
    public function startArbitration($orderId)
    {
        try {
            $data = $this->encodeFunction(
                'startArbitration',
                ['uint256'],
                [$orderId]
            );

            $txHash = $this->sendTransaction($data);

            Log::info('智能合约发起仲裁成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash,
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('智能合约发起仲裁失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 执行仲裁裁决
     * 
     * @param int $orderId 订单ID
     * @param bool $releaseToMerchant true=释放给承兑商 false=退回平台
     * @return string 交易哈希
     */
    public function executeArbitration($orderId, $releaseToMerchant)
    {
        try {
            $data = $this->encodeFunction(
                'executeArbitration',
                ['uint256', 'bool'],
                [$orderId, $releaseToMerchant]
            );

            $txHash = $this->sendTransaction($data);

            Log::info('智能合约执行仲裁成功', [
                'order_id' => $orderId,
                'release_to_merchant' => $releaseToMerchant,
                'tx_hash' => $txHash,
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('智能合约执行仲裁失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 查询订单信息
     * 
     * @param int $orderId 订单ID
     * @return array 订单信息
     */
    public function getOrder($orderId)
    {
        try {
            $data = $this->encodeFunction(
                'getOrder',
                ['uint256'],
                [$orderId]
            );

            $result = $this->call($data);

            return $this->decodeOrderResult($result);
        } catch (\Exception $e) {
            Log::error('查询合约订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 发送交易到区块链
     */
    protected function sendTransaction($data, $value = '0x0')
    {
        // 获取nonce
        $nonce = $this->getNonce();

        // 获取gas价格
        $gasPrice = $this->getGasPrice();

        // 估算gas限制
        $gasLimit = '0x' . dechex(300000); // 30万gas

        // 构建交易
        $transaction = [
            'from' => $this->platformWallet,
            'to' => $this->contractAddress,
            'value' => $value,
            'data' => $data,
            'nonce' => $nonce,
            'gasPrice' => $gasPrice,
            'gasLimit' => $gasLimit,
            'chainId' => $this->chainId,
        ];

        // 签名交易
        $signedTx = $this->signTransaction($transaction);

        // 发送交易到BSC RPC节点
        $response = Http::post($this->rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => 'eth_sendRawTransaction',
            'params' => [$signedTx],
            'id' => 1,
        ]);

        if (!$response->successful()) {
            throw new \Exception('BSC RPC调用失败: ' . $response->body());
        }

        $result = $response->json();

        if (isset($result['error'])) {
            throw new \Exception('BSC交易失败: ' . $result['error']['message']);
        }

        Log::info('BSC交易发送成功', [
            'tx_hash' => $result['result'],
            'contract' => $this->contractAddress,
            'chain_id' => $this->chainId,
        ]);

        return $result['result'];
    }

    /**
     * 调用合约方法（只读）
     */
    protected function call($data)
    {
        $response = Http::post($this->rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => 'eth_call',
            'params' => [
                [
                    'to' => $this->contractAddress,
                    'data' => $data,
                ],
                'latest'
            ],
            'id' => 1,
        ]);

        $result = $response->json();

        if (isset($result['error'])) {
            throw new \Exception('调用合约失败: ' . $result['error']['message']);
        }

        return $result['result'];
    }

    /**
     * 获取账户nonce
     */
    protected function getNonce()
    {
        $response = Http::post($this->rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => 'eth_getTransactionCount',
            'params' => [$this->platformWallet, 'pending'],
            'id' => 1,
        ]);

        $result = $response->json();
        return $result['result'];
    }

    /**
     * 获取gas价格
     */
    protected function getGasPrice()
    {
        $response = Http::post($this->rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => 'eth_gasPrice',
            'params' => [],
            'id' => 1,
        ]);

        $result = $response->json();
        return $result['result'];
    }

    /**
     * 编码函数调用
     */
    protected function encodeFunction($functionName, $types, $values)
    {
        // 计算函数选择器
        $signature = $functionName . '(' . implode(',', $types) . ')';
        $selector = substr(hash('sha3-256', $signature), 0, 8);

        // 编码参数
        $encoded = $selector;
        foreach ($values as $i => $value) {
            $encoded .= $this->encodeParameter($types[$i], $value);
        }

        return '0x' . $encoded;
    }

    /**
     * 编码参数
     */
    protected function encodeParameter($type, $value)
    {
        if ($type === 'uint256') {
            return str_pad(dechex($value), 64, '0', STR_PAD_LEFT);
        } elseif ($type === 'address') {
            return str_pad(str_replace('0x', '', $value), 64, '0', STR_PAD_LEFT);
        } elseif ($type === 'bool') {
            return str_pad($value ? '1' : '0', 64, '0', STR_PAD_LEFT);
        } elseif ($type === 'uint8') {
            return str_pad(dechex($value), 64, '0', STR_PAD_LEFT);
        }

        throw new \Exception('不支持的参数类型: ' . $type);
    }

    /**
     * 签名交易
     * 使用外部签名服务或库
     */
    protected function signTransaction($transaction)
    {
        // 方案1：使用外部签名服务（推荐生产环境）
        if (env('USE_EXTERNAL_SIGNER', false)) {
            return $this->signWithExternalService($transaction);
        }

        // 方案2：使用PHP库签名（使用已安装的 sc0vu/web3.php 或 web3p/ethereum-tx）
        if (class_exists('\Web3p\EthereumTx\Transaction')) {
            return $this->signWithWeb3Php($transaction);
        }
        
        // 兼容 sc0vu/web3.php
        if (class_exists('\Web3\Web3')) {
            return $this->signWithWeb3Php($transaction);
        }

        // 方案3：临时方案 - 返回模拟交易哈希（仅用于测试）
        if (env('APP_ENV') === 'local') {
            Log::warning('使用模拟交易签名（仅测试环境）');
            return '0x' . bin2hex(random_bytes(32));
        }

        throw new \Exception('交易签名功能未配置，请安装 web3p/web3.php 或配置外部签名服务');
    }

    /**
     * 使用外部签名服务
     */
    protected function signWithExternalService($transaction)
    {
        $signerUrl = env('EXTERNAL_SIGNER_URL');
        
        $response = Http::post($signerUrl, [
            'transaction' => $transaction,
            'private_key' => $this->privateKey,
        ]);

        if (!$response->successful()) {
            throw new \Exception('外部签名服务失败');
        }

        return $response->json()['signed_tx'];
    }

    /**
     * 使用Web3.php库签名
     */
    protected function signWithWeb3Php($transaction)
    {
        // 使用 sc0vu/web3.php 或 web3p/ethereum-tx 库签名
        try {
            // 方案1：使用 sc0vu/web3.php
            if (class_exists('\Web3\Web3')) {
                $web3 = new \Web3\Web3(new \Web3\Providers\HttpProvider($this->rpcUrl));
                
                // 构建原始交易
                $rawTx = [
                    'nonce' => $transaction['nonce'],
                    'gasPrice' => $transaction['gasPrice'],
                    'gas' => $transaction['gasLimit'],
                    'to' => $transaction['to'],
                    'value' => $transaction['value'],
                    'data' => $transaction['data'],
                    'chainId' => $transaction['chainId'],
                ];
                
                // 使用ethereum-tx签名
                if (class_exists('\Web3p\EthereumTx\Transaction')) {
                    $tx = new \Web3p\EthereumTx\Transaction($rawTx);
                    $signedTx = '0x' . $tx->sign($this->privateKey);
                    return $signedTx;
                }
            }
            
            // 方案2：使用 web3p/ethereum-tx 直接签名
            if (class_exists('\Web3p\EthereumTx\Transaction')) {
                $rawTx = [
                    'nonce' => $this->hexToInt($transaction['nonce']),
                    'gasPrice' => $this->hexToInt($transaction['gasPrice']),
                    'gasLimit' => $this->hexToInt($transaction['gasLimit']),
                    'to' => $transaction['to'],
                    'value' => $this->hexToInt($transaction['value']),
                    'data' => $transaction['data'],
                    'chainId' => $transaction['chainId'],
                ];
                
                $tx = new \Web3p\EthereumTx\Transaction($rawTx);
                $signedTx = '0x' . $tx->sign($this->privateKey);
                return $signedTx;
            }
            
            throw new \Exception('未找到可用的签名库');
        } catch (\Exception $e) {
            Log::error('Web3签名失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
    
    /**
     * 将十六进制转换为整数
     */
    protected function hexToInt($hex)
    {
        if (is_string($hex) && strpos($hex, '0x') === 0) {
            return hexdec($hex);
        }
        return $hex;
    }

    /**
     * 转换为Wei
     */
    protected function toWei($amount, $decimals = 18)
    {
        $multiplier = bcpow('10', (string)$decimals, 0);
        return bcmul($amount, $multiplier, 0);
    }

    /**
     * 从Wei转换
     */
    protected function fromWei($wei, $decimals = 18)
    {
        $divisor = bcpow('10', (string)$decimals, 0);
        return bcdiv($wei, $divisor, $decimals);
    }

    /**
     * 解码订单结果
     */
    protected function decodeOrderResult($result)
    {
        // TODO: 实现结果解码
        return [];
    }
}
