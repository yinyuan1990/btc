<?php

namespace App\Services;

use App\Models\SmartContractTransaction;
use Illuminate\Support\Facades\Log;
use Exception;
use Web3\Web3;
use Web3\Contract;
use Web3\Utils;

/**
 * 智能合约服务 V2 - 真实BSC区块链集成
 * 负责与BSC链上的USDT托管合约交互
 */
class SmartContractServiceV2
{
    protected $web3;
    protected $contract;
    protected $rpcUrl;
    protected $chainId;
    protected $escrowContractAddress;
    protected $usdtContractAddress;
    protected $privateKey;
    protected $platformAddress;
    protected $gasLimit;
    protected $gasPrice;
    protected $contractAbi;

    public function __construct()
    {
        $this->rpcUrl = config('blockchain.bsc.rpc_url');
        $this->chainId = config('blockchain.bsc.chain_id');
        $this->escrowContractAddress = config('blockchain.bsc.escrow_contract_address');
        $this->usdtContractAddress = config('blockchain.bsc.usdt_contract_address');
        $this->privateKey = config('blockchain.bsc.private_key');
        $this->platformAddress = config('blockchain.bsc.platform_address');
        $this->gasLimit = config('blockchain.bsc.gas_limit');
        $this->gasPrice = config('blockchain.bsc.gas_price');
        
        // 初始化Web3
        $this->web3 = new Web3($this->rpcUrl);
        
        // 加载合约ABI
        $this->contractAbi = $this->loadContractAbi();
        
        // 初始化合约实例
        if ($this->contractAbi && $this->escrowContractAddress) {
            $this->contract = new Contract($this->web3->provider, $this->contractAbi);
        }
    }

    /**
     * 加载合约ABI
     */
    protected function loadContractAbi()
    {
        $abiPath = storage_path('app/contracts/USDTEscrow.json');
        
        if (!file_exists($abiPath)) {
            Log::warning('Contract ABI file not found', ['path' => $abiPath]);
            return null;
        }
        
        $abiContent = file_get_contents($abiPath);
        $abiData = json_decode($abiContent, true);
        
        return $abiData['abi'] ?? null;
    }


    /**
     * 托管USDT到合约
     *
     * @param string $fromAddress 发送地址
     * @param string $toAddress 接收地址（承兑商）
     * @param float $amount USDT金额
     * @param int $orderId 订单ID
     * @return array ['tx_hash' => '0x...', 'status' => 'pending']
     * @throws Exception
     */
    public function escrowUSDT(string $fromAddress, string $toAddress, float $amount, int $orderId): array
    {
        try {
            Log::info('Smart contract escrow USDT', [
                'from' => $fromAddress,
                'to' => $toAddress,
                'amount' => $amount,
                'order_id' => $orderId,
            ]);

            // 验证配置
            $this->validateConfig();

            // 转换金额为Wei单位 (USDT使用6位小数)
            $amountWei = $this->toWei($amount, 6);

            // 调用智能合约的lockUSDT方法
            $txHash = $this->callContractMethod('lockUSDT', [
                $orderId,
                $toAddress,
                $amountWei,
                2 // orderType: 2=卖出订单
            ]);

            // 记录合约交易
            $transaction = SmartContractTransaction::create([
                'order_id' => $orderId,
                'tx_hash' => $txHash,
                'action' => 'escrow',
                'from_address' => $fromAddress,
                'to_address' => $toAddress,
                'amount' => $amount,
                'gas_used' => null,
                'gas_price' => $this->gasPrice * 1000000000,
                'status' => 'pending',
                'confirmation_count' => 0,
            ]);

            Log::info('Smart contract escrow transaction created', [
                'tx_hash' => $txHash,
                'transaction_id' => $transaction->id,
            ]);

            return [
                'tx_hash' => $txHash,
                'status' => 'pending',
                'transaction_id' => $transaction->id,
            ];
        } catch (Exception $e) {
            Log::error('Smart contract escrow failed', [
                'error' => $e->getMessage(),
                'order_id' => $orderId,
            ]);
            throw new Exception('托管USDT失败: ' . $e->getMessage());
        }
    }

    /**
     * 释放USDT给买家
     *
     * @param int $orderId 订单ID
     * @param string $toAddress 接收地址
     * @return array ['tx_hash' => '0x...', 'status' => 'pending']
     * @throws Exception
     */
    public function releaseUSDT(int $orderId, string $toAddress): array
    {
        try {
            Log::info('Smart contract release USDT', [
                'order_id' => $orderId,
                'to' => $toAddress,
            ]);

            // 验证配置
            $this->validateConfig();

            // 查找托管交易
            $escrowTx = SmartContractTransaction::where('order_id', $orderId)
                ->where('action', 'escrow')
                ->where('status', 'confirmed')
                ->first();

            if (!$escrowTx) {
                throw new Exception('未找到已确认的托管交易');
            }

            // 调用智能合约的releaseUSDT方法
            $txHash = $this->callContractMethod('releaseUSDT', [$orderId]);

            // 记录释放交易
            $transaction = SmartContractTransaction::create([
                'order_id' => $orderId,
                'tx_hash' => $txHash,
                'action' => 'release',
                'from_address' => $this->escrowContractAddress,
                'to_address' => $toAddress,
                'amount' => $escrowTx->amount,
                'gas_used' => null,
                'gas_price' => $this->gasPrice * 1000000000,
                'status' => 'pending',
                'confirmation_count' => 0,
            ]);

            Log::info('Smart contract release transaction created', [
                'tx_hash' => $txHash,
                'transaction_id' => $transaction->id,
            ]);

            return [
                'tx_hash' => $txHash,
                'status' => 'pending',
                'transaction_id' => $transaction->id,
            ];
        } catch (Exception $e) {
            Log::error('Smart contract release failed', [
                'error' => $e->getMessage(),
                'order_id' => $orderId,
            ]);
            throw new Exception('释放USDT失败: ' . $e->getMessage());
        }
    }


    /**
     * 退回USDT给卖家
     *
     * @param int $orderId 订单ID
     * @param string $toAddress 接收地址
     * @return array ['tx_hash' => '0x...', 'status' => 'pending']
     * @throws Exception
     */
    public function refundUSDT(int $orderId, string $toAddress): array
    {
        try {
            Log::info('Smart contract refund USDT', [
                'order_id' => $orderId,
                'to' => $toAddress,
            ]);

            // 验证配置
            $this->validateConfig();

            // 查找托管交易
            $escrowTx = SmartContractTransaction::where('order_id', $orderId)
                ->where('action', 'escrow')
                ->whereIn('status', ['pending', 'confirmed'])
                ->first();

            if (!$escrowTx) {
                throw new Exception('未找到托管交易');
            }

            // 调用智能合约的cancelOrder方法
            $txHash = $this->callContractMethod('cancelOrder', [$orderId]);

            // 记录退回交易
            $transaction = SmartContractTransaction::create([
                'order_id' => $orderId,
                'tx_hash' => $txHash,
                'action' => 'refund',
                'from_address' => $this->escrowContractAddress,
                'to_address' => $toAddress,
                'amount' => $escrowTx->amount,
                'gas_used' => null,
                'gas_price' => $this->gasPrice * 1000000000,
                'status' => 'pending',
                'confirmation_count' => 0,
            ]);

            Log::info('Smart contract refund transaction created', [
                'tx_hash' => $txHash,
                'transaction_id' => $transaction->id,
            ]);

            return [
                'tx_hash' => $txHash,
                'status' => 'pending',
                'transaction_id' => $transaction->id,
            ];
        } catch (Exception $e) {
            Log::error('Smart contract refund failed', [
                'error' => $e->getMessage(),
                'order_id' => $orderId,
            ]);
            throw new Exception('退回USDT失败: ' . $e->getMessage());
        }
    }

    /**
     * 调用合约方法
     *
     * @param string $method 方法名
     * @param array $params 参数
     * @return string 交易哈希
     * @throws Exception
     */
    protected function callContractMethod(string $method, array $params): string
    {
        if (!$this->contract) {
            throw new Exception('合约未初始化');
        }

        // 构建交易数据
        $data = $this->contract->at($this->escrowContractAddress)->getData($method, ...$params);

        // 获取nonce
        $nonce = $this->getNonce($this->platformAddress);

        // 构建交易
        $transaction = [
            'from' => $this->platformAddress,
            'to' => $this->escrowContractAddress,
            'gas' => '0x' . dechex($this->gasLimit),
            'gasPrice' => '0x' . dechex($this->gasPrice * 1000000000),
            'nonce' => '0x' . dechex($nonce),
            'chainId' => $this->chainId,
            'data' => $data,
        ];

        // 签名交易
        $signedTx = $this->signTransaction($transaction);

        // 发送交易
        $txHash = $this->sendRawTransaction($signedTx);

        return $txHash;
    }

    /**
     * 获取账户nonce
     */
    protected function getNonce(string $address): int
    {
        $nonce = 0;
        
        $this->web3->eth->getTransactionCount($address, 'pending', function ($err, $count) use (&$nonce) {
            if ($err !== null) {
                throw new Exception('获取nonce失败: ' . $err->getMessage());
            }
            $nonce = hexdec($count->toString());
        });

        return $nonce;
    }

    /**
     * 签名交易
     */
    protected function signTransaction(array $transaction): string
    {
        // 使用web3.php的签名功能
        $eth = $this->web3->eth;
        
        $signedTx = '';
        $eth->accounts->signTransaction($transaction, $this->privateKey, function ($err, $signed) use (&$signedTx) {
            if ($err !== null) {
                throw new Exception('签名交易失败: ' . $err->getMessage());
            }
            $signedTx = $signed->rawTransaction;
        });

        return $signedTx;
    }

    /**
     * 发送原始交易
     */
    protected function sendRawTransaction(string $signedTx): string
    {
        $txHash = '';
        
        $this->web3->eth->sendRawTransaction($signedTx, function ($err, $hash) use (&$txHash) {
            if ($err !== null) {
                throw new Exception('发送交易失败: ' . $err->getMessage());
            }
            $txHash = $hash;
        });

        return $txHash;
    }


    /**
     * 查询交易状态
     *
     * @param string $txHash 交易哈希
     * @return array ['status' => 'pending|confirmed|failed', 'confirmations' => 0, ...]
     * @throws Exception
     */
    public function getTransactionStatus(string $txHash): array
    {
        try {
            // 从数据库查询交易记录
            $transaction = SmartContractTransaction::where('tx_hash', $txHash)->first();

            if (!$transaction) {
                throw new Exception('交易记录不存在');
            }

            // 查询链上交易状态
            $receipt = null;
            $this->web3->eth->getTransactionReceipt($txHash, function ($err, $rec) use (&$receipt) {
                if ($err === null && $rec !== null) {
                    $receipt = $rec;
                }
            });

            if ($receipt) {
                // 交易已确认
                $status = $receipt->status === '0x1' ? 'confirmed' : 'failed';
                $gasUsed = hexdec($receipt->gasUsed);
                
                // 获取确认数
                $confirmations = $this->getConfirmationCount($txHash);

                // 更新数据库
                $transaction->update([
                    'status' => $status,
                    'gas_used' => $gasUsed,
                    'confirmation_count' => $confirmations,
                    'confirmed_at' => $status === 'confirmed' ? now() : null,
                ]);

                return [
                    'tx_hash' => $txHash,
                    'status' => $status,
                    'confirmations' => $confirmations,
                    'gas_used' => $gasUsed,
                    'error_message' => $transaction->error_message,
                    'created_at' => $transaction->created_at->toDateTimeString(),
                    'confirmed_at' => $transaction->confirmed_at ? $transaction->confirmed_at->toDateTimeString() : null,
                ];
            }

            // 交易还在pending
            return [
                'tx_hash' => $txHash,
                'status' => 'pending',
                'confirmations' => 0,
                'gas_used' => null,
                'error_message' => null,
                'created_at' => $transaction->created_at->toDateTimeString(),
                'confirmed_at' => null,
            ];
        } catch (Exception $e) {
            Log::error('Get transaction status failed', [
                'error' => $e->getMessage(),
                'tx_hash' => $txHash,
            ]);
            throw new Exception('查询交易状态失败: ' . $e->getMessage());
        }
    }

    /**
     * 查询交易确认数
     *
     * @param string $txHash 交易哈希
     * @return int 确认数
     * @throws Exception
     */
    public function getConfirmationCount(string $txHash): int
    {
        try {
            $receipt = null;
            $this->web3->eth->getTransactionReceipt($txHash, function ($err, $rec) use (&$receipt) {
                if ($err === null && $rec !== null) {
                    $receipt = $rec;
                }
            });

            if (!$receipt) {
                return 0;
            }

            $currentBlock = 0;
            $this->web3->eth->blockNumber(function ($err, $block) use (&$currentBlock) {
                if ($err === null) {
                    $currentBlock = hexdec($block->toString());
                }
            });

            $txBlock = hexdec($receipt->blockNumber);
            $confirmations = $currentBlock - $txBlock;

            return max(0, $confirmations);
        } catch (Exception $e) {
            Log::error('Get confirmation count failed', [
                'error' => $e->getMessage(),
                'tx_hash' => $txHash,
            ]);
            return 0;
        }
    }

    /**
     * 验证配置
     *
     * @throws Exception
     */
    protected function validateConfig(): void
    {
        if (empty($this->escrowContractAddress)) {
            throw new Exception('托管合约地址未配置');
        }

        if (empty($this->privateKey)) {
            throw new Exception('平台私钥未配置');
        }

        if (empty($this->rpcUrl)) {
            throw new Exception('RPC节点地址未配置');
        }

        if (!$this->contract) {
            throw new Exception('合约ABI未加载');
        }
    }

    /**
     * 转换金额为Wei单位
     *
     * @param float $amount 金额
     * @param int $decimals 小数位数
     * @return string Wei单位的金额
     */
    protected function toWei(float $amount, int $decimals = 18): string
    {
        $multiplier = bcpow('10', (string)$decimals, 0);
        return bcmul((string)$amount, $multiplier, 0);
    }

    /**
     * 从Wei单位转换为普通金额
     *
     * @param string $wei Wei单位的金额
     * @param int $decimals 小数位数
     * @return float 普通金额
     */
    protected function fromWei(string $wei, int $decimals = 18): float
    {
        $divisor = bcpow('10', (string)$decimals, 0);
        return (float)bcdiv($wei, $divisor, 8);
    }
}
