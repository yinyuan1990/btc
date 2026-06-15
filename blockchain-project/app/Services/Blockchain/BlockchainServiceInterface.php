<?php

namespace App\Services\Blockchain;

interface BlockchainServiceInterface
{
    // ==================== 商户池 ====================

    public function lockFromMerchantPool(int $orderId, string $merchantAddress, string $buyerAddress, string $amount, int $feeRate = 0): array;

    public function releaseUSDT(int $orderId): array;

    // ==================== 外汇池 ====================

    public function lockFromForexPool(int $orderId, string $forexPlatformAddress, string $merchantAddress, string $amount, int $feeRate = 0): array;

    public function releaseToMerchant(int $orderId): array;

    // ==================== 订单管理 ====================

    public function cancelOrder(int $orderId): array;

    public function freezeOrder(int $orderId): array;

    public function executeArbitration(int $orderId, string $recipientAddress): array;

    // ==================== 费率配置 ====================

    public function setDefaultFeeRate(int $rateBps): array;

    public function setMerchantFeeRate(string $merchantAddress, int $rateBps): array;

    public function setFeeAddresses(string $platform, string $channel, string $business, string $forex): array;

    public function setFeeRatios(int $platform, int $channel, int $business, int $forex): array;

    // ==================== 批量结算 ====================

    public function batchSettleFees(): array;

    // ==================== 查询 ====================

    public function getMerchantBalance(string $address): array;

    public function getOrderInfo(int $orderId): array;

    public function getForexBalance(string $address): string;

    public function getPendingFees(): string;

    public function getContractBalance(): string;

    public function getUSDTBalance(string $address): string;

    public function getTRXBalance(string $address): string;

    // ==================== 充值合约 ====================

    /**
     * 授权 Escrow 合约使用平台钱包中的 USDT
     * 调用 USDT 合约的 approve(escrowAddress, amount)
     */
    public function approveUsdtToEscrow(string $amount): array;

    /**
     * 将 USDT 从平台钱包充值到 Escrow 合约的商户池
     * 调用 Escrow 合约的 depositMerchant(amount)，资金记录在 msg.sender（平台地址）名下
     */
    public function depositMerchantPool(string $amount): array;

    // ==================== 外汇池充值 ====================

    /**
     * 用指定外汇平台地址 approve Escrow 合约使用其 USDT
     */
    public function approveForexToEscrow(string $forexAddress, string $forexPrivateKey, string $amount): array;

    /**
     * 用指定外汇平台地址调用 depositForex(amount)，将 USDT 充入合约外汇池
     */
    public function depositForexPool(string $forexAddress, string $forexPrivateKey, string $amount): array;

    // ==================== 转账 ====================

    public function transferUsdt(string $toAddress, string $amount): string;

    /**
     * 用指定地址(非平台钱包)发起 TRC20 USDT 转账
     */
    public function transferUsdtFrom(string $fromAddress, string $fromPrivateKey, string $toAddress, string $amount): string;
}
