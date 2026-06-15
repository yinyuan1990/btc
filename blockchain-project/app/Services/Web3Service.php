<?php

namespace App\Services;

use Web3\Web3;
use Web3\Contract;
use Web3\Utils;
use Illuminate\Support\Facades\Log;

class Web3Service
{
    private $web3;
    private $contract;
    private $contractAddress;
    private $platformPrivateKey;
    private $platformAddress;
    private $rpcUrl;
    private $contractInitialized = false;

    public function __construct()
    {
        $this->rpcUrl = config('blockchain.bsc_rpc_url');
        $this->contractAddress = config('blockchain.escrow_contract_address');
        $this->platformPrivateKey = config('blockchain.platform_private_key');
        $this->platformAddress = config('blockchain.platform_address');

        // 延迟初始化Web3和合约，避免启动时加载ABI文件
        $this->web3 = new Web3($this->rpcUrl);
    }

    /**
     * 初始化合约（延迟加载）
     */
    private function initContract()
    {
        if ($this->contractInitialized) {
            return;
        }

        // 加载合约ABI
        $abi = $this->getContractABI();
        $this->contract = new Contract($this->rpcUrl, $abi);
        $this->contractInitialized = true;
    }

    /**
     * 查询承兑商余额
     */
    public function getMerchantBalance(string $merchantAddress): array
    {
        try {
            $this->initContract();
            $this->contract->at($this->contractAddress)->call('getMerchantBalance', $merchantAddress, function ($err, $result) use (&$balance) {
                if ($err !== null) {
                    throw new \Exception($err->getMessage());
                }
                $balance = $result;
            });

            return [
                'total' => $balance['total']->toString(),
                'locked' => $balance['locked']->toString(),
                'available' => $balance['available']->toString(),
            ];
        } catch (\Exception $e) {
            Log::error('查询承兑商余额失败', [
                'merchant' => $merchantAddress,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * 锁定USDT（创建订单）
     */
    public function lockUSDT(int $orderId, string $merchantAddress, string $usdtAmount, int $orderType): string
    {
        try {
            $this->initContract();
            // 构建交易数据
            $data = $this->contract->at($this->contractAddress)->getData('lockUSDT', $orderId, $merchantAddress, $usdtAmount, $orderType);

            // 发送交易
            $txHash = $this->sendTransaction($data);

            Log::info('锁定USDT成功', [
                'order_id' => $orderId,
                'merchant' => $merchantAddress,
                'amount' => $usdtAmount,
                'type' => $orderType,
                'tx_hash' => $txHash
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('锁定USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * 释放USDT（完成订单）
     */
    public function releaseUSDT(int $orderId, string $recipientAddress): string
    {
        try {
            $this->initContract();
            // 构建交易数据
            $data = $this->contract->at($this->contractAddress)->getData('releaseUSDT', $orderId, $recipientAddress);

            // 发送交易
            $txHash = $this->sendTransaction($data);

            Log::info('释放USDT成功', [
                'order_id' => $orderId,
                'recipient' => $recipientAddress,
                'tx_hash' => $txHash
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('释放USDT失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * 取消订单
     */
    public function cancelOrder(int $orderId): string
    {
        try {
            $this->initContract();
            // 构建交易数据
            $data = $this->contract->at($this->contractAddress)->getData('cancelOrder', $orderId);

            // 发送交易
            $txHash = $this->sendTransaction($data);

            Log::info('取消订单成功', [
                'order_id' => $orderId,
                'tx_hash' => $txHash
            ]);

            return $txHash;
        } catch (\Exception $e) {
            Log::error('取消订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * 查询订单信息
     */
    public function getOrder(int $orderId): array
    {
        try {
            $this->initContract();
            $this->contract->at($this->contractAddress)->call('getOrder', $orderId, function ($err, $result) use (&$order) {
                if ($err !== null) {
                    throw new \Exception($err->getMessage());
                }
                $order = $result;
            });

            return [
                'order_id' => $order['orderId']->toString(),
                'platform_wallet' => $order['platformWallet'],
                'merchant_wallet' => $order['merchantWallet'],
                'usdt_amount' => $order['usdtAmount']->toString(),
                'cny_amount' => $order['cnyAmount']->toString(),
                'status' => $order['status'],
                'is_arbitrated' => $order['isArbitrated'],
                'create_time' => $order['createTime']->toString(),
                'order_type' => $order['orderType'],
            ];
        } catch (\Exception $e) {
            Log::error('查询订单失败', [
                'order_id' => $orderId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * 发送交易
     */
    private function sendTransaction(string $data): string
    {
        // 获取nonce
        $nonce = $this->getNonce($this->platformAddress);

        // 获取gas price
        $gasPrice = $this->getGasPrice();

        // 估算gas limit
        $gasLimit = '200000'; // 可以根据实际情况调整

        // 构建交易
        $transaction = [
            'from' => $this->platformAddress,
            'to' => $this->contractAddress,
            'gas' => '0x' . dechex($gasLimit),
            'gasPrice' => '0x' . dechex($gasPrice),
            'nonce' => '0x' . dechex($nonce),
            'data' => $data,
            'chainId' => config('blockchain.chain_id', 97), // BSC测试网
        ];

        // 签名交易
        $signedTx = $this->signTransaction($transaction);

        // 发送交易
        $txHash = null;
        $this->web3->eth->sendRawTransaction('0x' . $signedTx, function ($err, $hash) use (&$txHash) {
            if ($err !== null) {
                throw new \Exception($err->getMessage());
            }
            $txHash = $hash;
        });

        return $txHash;
    }

    /**
     * 获取nonce
     */
    private function getNonce(string $address): int
    {
        $nonce = 0;
        $this->web3->eth->getTransactionCount($address, 'pending', function ($err, $count) use (&$nonce) {
            if ($err !== null) {
                throw new \Exception($err->getMessage());
            }
            $nonce = $count->toInt();
        });
        return $nonce;
    }

    /**
     * 获取gas price
     */
    private function getGasPrice(): int
    {
        $gasPrice = 0;
        $this->web3->eth->gasPrice(function ($err, $price) use (&$gasPrice) {
            if ($err !== null) {
                throw new \Exception($err->getMessage());
            }
            $gasPrice = $price->toInt();
        });
        return $gasPrice;
    }

    /**
     * 签名交易
     */
    private function signTransaction(array $transaction): string
    {
        // 使用 web3.php 的签名功能
        // 注意：这里需要安装 kornrunner/keccak 和 simplito/elliptic-php
        
        // 简化版本，实际使用时需要完整实现
        // 建议使用 web3.php 的 PersonalTransaction 类
        
        throw new \Exception('签名功能需要完整实现');
    }

    /**
     * 获取合约ABI
     */
    private function getContractABI(): string
    {
        // 从文件加载ABI
        $abiPath = storage_path('blockchain/USDTEscrow.json');
        if (!file_exists($abiPath)) {
            Log::warning('合约ABI文件不存在，使用空ABI', ['path' => $abiPath]);
            // 返回空ABI数组，避免应用启动失败
            return json_encode([]);
        }
        
        $abiJson = file_get_contents($abiPath);
        $abi = json_decode($abiJson, true);
        
        if (!isset($abi['abi'])) {
            Log::warning('ABI文件格式错误，使用空ABI');
            return json_encode([]);
        }
        
        return json_encode($abi['abi']);
    }

    /**
     * 等待交易确认
     */
    public function waitForTransaction(string $txHash, int $maxAttempts = 30): bool
    {
        $attempts = 0;
        
        while ($attempts < $maxAttempts) {
            $receipt = null;
            $this->web3->eth->getTransactionReceipt($txHash, function ($err, $result) use (&$receipt) {
                if ($err === null && $result !== null) {
                    $receipt = $result;
                }
            });

            if ($receipt !== null) {
                // 检查交易状态
                $status = hexdec($receipt->status);
                return $status === 1;
            }

            sleep(2); // 等待2秒
            $attempts++;
        }

        return false;
    }
}
