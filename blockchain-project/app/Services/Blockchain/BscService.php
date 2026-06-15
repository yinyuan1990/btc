<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class BscService
{
    protected $rpcUrl;
    protected $contractAddress;
    protected $privateKey;
    protected $fromAddress;

    public function __construct()
    {
        $this->rpcUrl = env('BSC_RPC_URL', 'https://bsc-dataseed.binance.org/');
        $this->contractAddress = env('USDT_CONTRACT_ADDRESS', '0x55d398326f99059fF775485246999027B3197955');
        $this->privateKey = env('BSC_PRIVATE_KEY');
        $this->fromAddress = env('BSC_FROM_ADDRESS');
    }

    /**
     * 转账 USDT
     * 
     * @param string $toAddress 接收地址
     * @param float $amount 转账金额
     * @return string 交易哈希
     */
    public function transferUsdt($toAddress, $amount)
    {
        try {
            // 验证地址格式
            if (!$this->isValidAddress($toAddress)) {
                throw new \Exception('无效的 BSC 地址');
            }

            // 转换金额为 Wei（USDT 使用 18 位小数）
            $amountInWei = $this->toWei($amount, 18);

            // 构建转账数据
            $data = $this->buildTransferData($toAddress, $amountInWei);

            // 获取 nonce
            $nonce = $this->getNonce($this->fromAddress);

            // 获取 Gas Price
            $gasPrice = $this->getGasPrice();

            // 估算 Gas Limit
            $gasLimit = 100000; // USDT 转账通常需要约 65000 gas

            // 构建交易
            $transaction = [
                'nonce' => $nonce,
                'gasPrice' => $gasPrice,
                'gasLimit' => $gasLimit,
                'to' => $this->contractAddress,
                'value' => '0x0',
                'data' => $data,
                'chainId' => 56, // BSC 主网
            ];

            // 签名交易
            $signedTx = $this->signTransaction($transaction);

            // 发送交易
            $txHash = $this->sendRawTransaction($signedTx);

            Log::info('BSC USDT 转账成功', [
                'to' => $toAddress,
                'amount' => $amount,
                'tx_hash' => $txHash,
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('BSC USDT 转账失败', [
                'to' => $toAddress,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * 验证地址格式
     */
    protected function isValidAddress($address)
    {
        return preg_match('/^0x[a-fA-F0-9]{40}$/', $address);
    }

    /**
     * 转换为 Wei
     */
    protected function toWei($amount, $decimals = 18)
    {
        $multiplier = bcpow('10', (string)$decimals);
        $amountInWei = bcmul((string)$amount, $multiplier, 0);
        return '0x' . dechex((int)$amountInWei);
    }

    /**
     * 构建 ERC20 转账数据
     */
    protected function buildTransferData($toAddress, $amount)
    {
        // ERC20 transfer 方法签名：transfer(address,uint256)
        $methodId = '0xa9059cbb';
        
        // 移除 0x 前缀并补齐到 64 位
        $toAddressHex = str_pad(substr($toAddress, 2), 64, '0', STR_PAD_LEFT);
        
        // 金额转换为 hex 并补齐到 64 位
        $amountHex = str_pad(substr($amount, 2), 64, '0', STR_PAD_LEFT);
        
        return $methodId . $toAddressHex . $amountHex;
    }

    /**
     * 获取账户 nonce
     */
    protected function getNonce($address)
    {
        $response = $this->rpcCall('eth_getTransactionCount', [$address, 'latest']);
        return hexdec($response);
    }

    /**
     * 获取 Gas Price
     */
    protected function getGasPrice()
    {
        $response = $this->rpcCall('eth_gasPrice', []);
        return $response;
    }

    /**
     * 签名交易（简化版，用于测试环境）
     * 生产环境请使用 web3.php 或 ethereum-php 库
     */
    protected function signTransaction($transaction)
    {
        // 检查是否为测试环境
        if (env('APP_ENV') !== 'production') {
            // 测试环境返回模拟的签名交易
            Log::info('BSC 测试模式：跳过真实签名');
            return '0x' . bin2hex(random_bytes(100));
        }
        
        // 生产环境需要完整实现
        // 方案 1: 使用 web3.php (推荐)
        if (class_exists('\Web3p\EthereumTx\Transaction')) {
            return $this->signWithWeb3p($transaction);
        }
        
        // 方案 2: 使用外部签名服务
        if (env('BSC_SIGNING_SERVICE_URL')) {
            return $this->signWithExternalService($transaction);
        }
        
        throw new \Exception('生产环境需要配置交易签名方式：安装 web3.php 或配置外部签名服务');
    }
    
    /**
     * 使用 web3.php 签名（需要安装 composer require web3p/web3.php）
     */
    protected function signWithWeb3p($transaction)
    {
        try {
            $tx = new \Web3p\EthereumTx\Transaction([
                'nonce' => '0x' . dechex($transaction['nonce']),
                'gasPrice' => $transaction['gasPrice'],
                'gasLimit' => '0x' . dechex($transaction['gasLimit']),
                'to' => $transaction['to'],
                'value' => $transaction['value'],
                'data' => $transaction['data'],
                'chainId' => $transaction['chainId'],
            ]);

            $signedTx = $tx->sign($this->privateKey);
            return '0x' . $signedTx;
        } catch (\Exception $e) {
            Log::error('Web3p 签名失败', ['error' => $e->getMessage()]);
            throw new \Exception('交易签名失败：' . $e->getMessage());
        }
    }
    
    /**
     * 使用外部签名服务
     */
    protected function signWithExternalService($transaction)
    {
        try {
            $response = Http::post(env('BSC_SIGNING_SERVICE_URL'), [
                'transaction' => $transaction,
                'private_key' => $this->privateKey,
            ]);
            
            $result = $response->json();
            
            if (!isset($result['signed_tx'])) {
                throw new \Exception('签名服务返回格式错误');
            }
            
            return $result['signed_tx'];
        } catch (\Exception $e) {
            Log::error('外部签名服务失败', ['error' => $e->getMessage()]);
            throw new \Exception('交易签名失败：' . $e->getMessage());
        }
    }

    /**
     * 发送原始交易
     */
    protected function sendRawTransaction($signedTx)
    {
        $response = $this->rpcCall('eth_sendRawTransaction', [$signedTx]);
        return $response;
    }

    /**
     * RPC 调用
     */
    protected function rpcCall($method, $params = [])
    {
        $response = Http::post($this->rpcUrl, [
            'jsonrpc' => '2.0',
            'method' => $method,
            'params' => $params,
            'id' => 1,
        ]);

        $result = $response->json();

        if (isset($result['error'])) {
            throw new \Exception('RPC Error: ' . $result['error']['message']);
        }

        return $result['result'];
    }

    /**
     * 查询交易状态
     */
    public function getTransactionReceipt($txHash)
    {
        return $this->rpcCall('eth_getTransactionReceipt', [$txHash]);
    }

    /**
     * 查询余额
     */
    public function getBalance($address)
    {
        // 查询 USDT 余额
        $methodId = '0x70a08231'; // balanceOf(address)
        $addressHex = str_pad(substr($address, 2), 64, '0', STR_PAD_LEFT);
        $data = $methodId . $addressHex;

        $response = $this->rpcCall('eth_call', [
            [
                'to' => $this->contractAddress,
                'data' => $data,
            ],
            'latest',
        ]);

        $balanceInWei = hexdec($response);
        return bcdiv((string)$balanceInWei, bcpow('10', '18'), 8);
    }
}
