<?php

namespace App\Services;

use App\Models\SmartContractTransaction;
use Illuminate\Support\Facades\Log;
use Exception;

/**
 * 智能合约服务
 * 负责与BSC链上的USDT托管合约交互
 */
class SmartContractService
{
    protected $rpcUrl;
    protected $chainId;
    protected $escrowContractAddress;
    protected $usdtContractAddress;
    protected $privateKey;
    protected $platformAddress;
    protected $gasLimit;
    protected $gasPrice;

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
    }

    /**
     * 托管USDT到合约
     *
     * @param string $fromAddress 发送地址
     * @param string $toAddress 接收地址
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

            // 转换金额为Wei单位 (USDT使用18位小数)
            $amountWei = $this->toWei($amount);

            // TODO: 实际调用智能合约
            // 这里需要使用Web3.php或类似库来调用合约
            // $web3 = new Web3($this->rpcUrl);
            // $contract = new Contract($web3->provider, $escrowContractABI);
            // $txHash = $contract->at($this->escrowContractAddress)->send('escrow', $fromAddress, $toAddress, $amountWei, ...);

            // 临时：生成模拟交易哈希
            $txHash = '0x' . bin2hex(random_bytes(32));

            // 记录合约交易
            $transaction = SmartContractTransaction::create([
                'order_id' => $orderId,
                'tx_hash' => $txHash,
                'action' => 'escrow',
                'from_address' => $fromAddress,
                'to_address' => $toAddress,
                'amount' => $amount,
                'gas_used' => null,
                'gas_price' => $this->gasPrice * 1000000000, // 转换为Wei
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

            // TODO: 实际调用智能合约释放USDT
            // $txHash = $contract->at($this->escrowContractAddress)->send('release', $orderId, $toAddress, ...);

            // 临时：生成模拟交易哈希
            $txHash = '0x' . bin2hex(random_bytes(32));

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

            // TODO: 实际调用智能合约退回USDT
            // $txHash = $contract->at($this->escrowContractAddress)->send('refund', $orderId, $toAddress, ...);

            // 临时：生成模拟交易哈希
            $txHash = '0x' . bin2hex(random_bytes(32));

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

            // TODO: 实际查询链上交易状态
            // $web3 = new Web3($this->rpcUrl);
            // $receipt = $web3->eth->getTransactionReceipt($txHash);
            // $confirmations = $this->getConfirmationCount($txHash);

            return [
                'tx_hash' => $txHash,
                'status' => $transaction->status,
                'confirmations' => $transaction->confirmation_count,
                'gas_used' => $transaction->gas_used,
                'error_message' => $transaction->error_message,
                'created_at' => $transaction->created_at->toDateTimeString(),
                'confirmed_at' => $transaction->confirmed_at ? $transaction->confirmed_at->toDateTimeString() : null,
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
            // TODO: 实际查询链上确认数
            // $web3 = new Web3($this->rpcUrl);
            // $receipt = $web3->eth->getTransactionReceipt($txHash);
            // $currentBlock = $web3->eth->blockNumber();
            // $confirmations = $currentBlock - $receipt->blockNumber;

            // 临时：从数据库返回
            $transaction = SmartContractTransaction::where('tx_hash', $txHash)->first();
            return $transaction ? $transaction->confirmation_count : 0;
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
    }

    /**
     * 转换金额为Wei单位
     *
     * @param float $amount 金额
     * @return string Wei单位的金额
     */
    protected function toWei(float $amount): string
    {
        // USDT使用18位小数
        return bcmul((string)$amount, '1000000000000000000', 0);
    }

    /**
     * 从Wei单位转换为普通金额
     *
     * @param string $wei Wei单位的金额
     * @return float 普通金额
     */
    protected function fromWei(string $wei): float
    {
        return (float)bcdiv($wei, '1000000000000000000', 8);
    }
}
