<?php

namespace App\Services\Escrow;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * 合约调用服务 - 通过 WeBASE 或直接 RPC 调用
 */
class ContractService
{
    protected Client $client;
    protected string $webaseUrl;
    protected string $contractAddress;
    protected string $platformAddress;

    public function __construct()
    {
        $this->client = new Client(['timeout' => 30]);
        $this->webaseUrl = config('escrow.webase_url', 'http://localhost:5002');
        $this->contractAddress = config('escrow.contract_address');
        $this->platformAddress = config('escrow.platform_address');
    }

    /**
     * 锁定USDT
     */
    public function lockUSDT(int $orderId, string $merchantWallet, string $amount, int $orderType): string
    {
        $amountWei = bcmul($amount, bcpow('10', '18'), 0);
        $cnyAmount = 0; // 由后端计算

        $params = [
            'orderId' => $orderId,
            'merchantWallet' => $merchantWallet,
            'usdtAmount' => $amountWei,
            'cnyAmount' => $cnyAmount,
            'orderType' => $orderType - 1, // 合约中 0=BUY, 1=SELL
        ];

        return $this->callContract('lockUSDT', $params);
    }

    /**
     * 释放USDT
     */
    public function releaseUSDT(int $orderId): string
    {
        return $this->callContract('releaseUSDT', ['orderId' => $orderId]);
    }

    /**
     * 取消订单
     */
    public function cancelOrder(int $orderId): string
    {
        return $this->callContract('cancelOrder', ['orderId' => $orderId]);
    }

    /**
     * 发起仲裁
     */
    public function startArbitration(int $orderId): string
    {
        return $this->callContract('startArbitration', ['orderId' => $orderId]);
    }

    /**
     * 执行仲裁
     */
    public function executeArbitration(int $orderId, bool $releaseToMerchant): string
    {
        return $this->callContract('executeArbitration', [
            'orderId' => $orderId,
            'releaseToMerchant' => $releaseToMerchant,
        ]);
    }

    /**
     * 配置分润
     */
    public function setProfitShare(array $addresses, array $rates): string
    {
        return $this->callContract('setProfitShare', [
            'addresses' => $addresses,
            'rates' => $rates,
        ]);
    }

    /**
     * 执行分润
     */
    public function executeProfitShare(string $feeAmount): string
    {
        $amountWei = bcmul($feeAmount, bcpow('10', '18'), 0);
        return $this->callContract('executeProfitShare', ['feeAmount' => $amountWei]);
    }

    /**
     * 查询订单
     */
    public function getOrder(int $orderId): array
    {
        return $this->callContractView('getOrder', ['orderId' => $orderId]);
    }

    /**
     * 缴纳保证金
     */
    public function depositMargin(string $merchantWallet, string $amount): string
    {
        $amountWei = bcmul($amount, bcpow('10', '18'), 0);
        return $this->callContract('depositMargin', [
            'merchant' => $merchantWallet,
            'amount' => $amountWei,
        ]);
    }

    /**
     * 申请退还保证金
     */
    public function requestWithdrawMargin(string $merchantWallet): string
    {
        return $this->callContract('requestWithdrawMargin', [
            'merchant' => $merchantWallet,
        ]);
    }

    /**
     * 执行退还保证金
     */
    public function executeWithdrawMargin(string $merchantWallet): string
    {
        return $this->callContract('executeWithdrawMargin', [
            'merchant' => $merchantWallet,
        ]);
    }

    /**
     * 查询保证金信息
     */
    public function getDeposit(string $merchantWallet): array
    {
        return $this->callContractView('getDeposit', ['merchant' => $merchantWallet]);
    }

    /**
     * 调用合约方法（写操作）
     */
    protected function callContract(string $method, array $params): string
    {
        try {
            $response = $this->client->post($this->webaseUrl . '/WeBASE-Front/trans/handle', [
                'json' => [
                    'contractAddress' => $this->contractAddress,
                    'funcName' => $method,
                    'funcParam' => array_values($params),
                    'user' => $this->platformAddress,
                    'groupId' => 1,
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            if (isset($result['transactionHash'])) {
                Log::info("Contract call success: {$method}", [
                    'txHash' => $result['transactionHash'],
                    'params' => $params,
                ]);
                return $result['transactionHash'];
            }

            throw new \Exception($result['message'] ?? 'Contract call failed');
        } catch (\Exception $e) {
            Log::error("Contract call failed: {$method}", [
                'error' => $e->getMessage(),
                'params' => $params,
            ]);
            throw $e;
        }
    }

    /**
     * 调用合约方法（读操作）
     */
    protected function callContractView(string $method, array $params): array
    {
        try {
            $response = $this->client->post($this->webaseUrl . '/WeBASE-Front/trans/query', [
                'json' => [
                    'contractAddress' => $this->contractAddress,
                    'funcName' => $method,
                    'funcParam' => array_values($params),
                    'groupId' => 1,
                ],
            ]);

            return json_decode($response->getBody()->getContents(), true);
        } catch (\Exception $e) {
            Log::error("Contract query failed: {$method}", ['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
