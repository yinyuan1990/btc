<?php

namespace App\Services\Blockchain;

use Illuminate\Support\Facades\Log;
use IEXBase\TronAPI\Tron;
use IEXBase\TronAPI\Provider\HttpProvider;

class TronContractServiceV2 implements BlockchainServiceInterface
{
    private $tron;
    private $apiUrl;
    private $escrowAddress;
    private $usdtAddress;
    private $platformAddress;
    private $platformPrivateKey;
    private $hyLog;


    private function hy(string $msg, array $data = []): void
    {
        $time = date('Y-m-d H:i:s');
        $line = "[{$time}] {$msg}";
        if ($data) {
            $line .= ' | ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $line .= "\n";
        @file_put_contents($this->hyLog, $line, FILE_APPEND | LOCK_EX);
    }

    public function __construct()
    {
        $this->hyLog = storage_path('logs/hy.log');
        $this->apiUrl = rtrim(config('blockchain.tron.api_url', 'https://tron-mainnet.gateway.tatum.io'), '/');
        $this->escrowAddress = config('blockchain.tron.escrow_address');
        $this->usdtAddress = config('blockchain.tron.usdt_address');
        $this->platformAddress = config('blockchain.tron.platform_address');
        $this->platformPrivateKey = config('blockchain.tron.platform_private_key');

        $this->hy('=== TronContractServiceV2 初始化 ===', [
            'api_url' => $this->apiUrl,
            'escrow' => $this->escrowAddress,
            'usdt' => $this->usdtAddress,
            'platform' => $this->platformAddress,
            'has_key' => !empty($this->platformPrivateKey),
        ]);

        try {
            $fullNode = new HttpProvider($this->apiUrl);
            $solidityNode = new HttpProvider($this->apiUrl);
            $eventServer = new HttpProvider($this->apiUrl);
            $this->tron = new Tron($fullNode, $solidityNode, $eventServer);
            if ($this->platformPrivateKey) {
                $pk = str_replace('0x', '', $this->platformPrivateKey);
                $this->tron->setPrivateKey($pk);
                $this->tron->setAddress($this->platformAddress);
            }
            $this->hy('初始化成功');
        } catch (\Throwable $e) {
            $this->hy('初始化失败', ['error' => $e->getMessage()]);
            Log::error('TronAPI init failed', ['error' => $e->getMessage()]);
        }
    }

    private function isMock(): bool
    {
        return config('app.env') === 'local';
    }

    private function mockTxHash(): string
    {
        return bin2hex(random_bytes(32));
    }

    private function ok(string $txHash): array
    {
        return ['success' => true, 'txHash' => $txHash, 'error' => null];
    }

    private function fail(string $error): array
    {
        return ['success' => false, 'txHash' => null, 'error' => $error];
    }

    /**
     * Base58 -> Hex (41-prefixed)
     */
    private function addressToHex(string $base58): string
    {
        return $this->tron->address2HexString($base58);
    }

    /**
     * Encode uint256
     */
    private function encodeUint(string $value): string
    {
        return str_pad(dechex(intval($value)), 64, '0', STR_PAD_LEFT);
    }

    /**
     * Encode address param (pad to 32 bytes)
     */
    private function encodeAddress(string $base58): string
    {
        $hex = $this->addressToHex($base58);
        $hex = ltrim($hex, '0x');
        if (substr($hex, 0, 2) === '41') {
            $hex = substr($hex, 2);
        }
        return str_pad($hex, 64, '0', STR_PAD_LEFT);
    }

    /**
     * Call a read-only contract method via triggerConstantContract
     */
    private function callConstant(string $contractAddr, string $functionSelector, string $parameter = ''): array
    {
        $url = $this->apiUrl . '/wallet/triggerconstantcontract';
        $body = [
            'owner_address' => $this->addressToHex($this->platformAddress),
            'contract_address' => $this->addressToHex($contractAddr),
            'function_selector' => $functionSelector,
            'parameter' => $parameter,
        ];

        $this->hy("callConstant: {$functionSelector}", ['contract' => $contractAddr, 'param' => $parameter]);

        $resp = $this->httpPost($url, $body);

        if (isset($resp['result']['result']) && $resp['result']['result'] === true) {
            return $resp['constant_result'] ?? [];
        }

        if (isset($resp['constant_result'])) {
            return $resp['constant_result'];
        }

        $this->hy("callConstant 失败", ['resp' => $resp]);
        return [];
    }

    /**
     * Call a write contract method via triggerSmartContract + sign + broadcast
     */
    /**
     * @param string|null $contractAddress 目标合约地址，null 时默认使用 escrowAddress
     */
    private function callContract(string $method, string $functionSelector, string $parameter, string $logTag, string $contractAddress = null): array
    {
        $targetContract = $contractAddress ?: $this->escrowAddress;
        $this->hy(">>> callContract: {$method}", ['selector' => $functionSelector, 'contract' => $targetContract, 'param' => $parameter]);

        try {
            if ($this->isMock()) {
                $hash = $this->mockTxHash();
                $this->hy("MOCK成功: {$method}", ['tx' => $hash]);
                return $this->ok($hash);
            }

            if (!$targetContract) {
                throw new \Exception("Contract address not configured for {$method}");
            }
            if (!$this->tron) {
                throw new \Exception('Tron instance is null');
            }

            $url = $this->apiUrl . '/wallet/triggersmartcontract';
            $body = [
                'owner_address' => $this->addressToHex($this->platformAddress),
                'contract_address' => $this->addressToHex($targetContract),
                'function_selector' => $functionSelector,
                'parameter' => $parameter,
                'fee_limit' => 150000000,
                'call_value' => 0,
            ];

            $this->hy("triggerSmartContract: {$method}...");
            $resp = $this->httpPost($url, $body);

            if (!isset($resp['transaction'])) {
                throw new \Exception('No transaction in response: ' . json_encode($resp));
            }

            $transaction = $resp['transaction'];
            $signed = $this->signTransactionLocal($transaction);

            $this->hy("广播交易: {$method}...");
            $broadcastUrl = $this->apiUrl . '/wallet/broadcasttransaction';
            $broadcastResp = $this->httpPost($broadcastUrl, $signed);

            if (!isset($broadcastResp['result']) || $broadcastResp['result'] !== true) {
                throw new \Exception('Broadcast failed: ' . json_encode($broadcastResp));
            }

            $txid = $transaction['txID'] ?? '';
            $this->hy("<<< 成功: {$method}", ['tx' => $txid]);
            Log::info("TRON {$logTag} ok", ['tx' => $txid]);
            return $this->ok($txid);

        } catch (\Throwable $e) {
            $this->hy("<<< 失败: {$method}", [
                'error' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);
            Log::error("TRON {$logTag} failed", ['error' => $e->getMessage()]);
            return $this->fail($e->getMessage());
        }
    }

    /**
     * TronGrid / FullNode HTTP 头（有 API Key 时带上，避免限流）
     */
    private function tronJsonHeaders(): array
    {
        $headers = ['Content-Type: application/json'];
        $key = (string)config('blockchain.tron.api_key', '');
        if ($key !== '') {
            $headers[] = 'TRON-PRO-API-KEY: ' . $key;
        }

        return $headers;
    }

    /**
     * 将合约地址转为与 gettransactioninfobyid 里 log.address 可比较的 40 位 hex（20 字节）。
     * API 返回的 log.address 通常无 41 前缀；addressToHex(base58) 常为 41 开头共 42 字节 hex。
     */
    private function contractHexForLogMatchFromBase58(string $base58Contract): string
    {
        $hex = $this->addressToHex($base58Contract);
        $h = strtolower(ltrim($hex, '0x'));
        if (strlen($h) >= 42 && substr($h, 0, 2) === '41') {
            $h = substr($h, 2);
        }
        if (strlen($h) > 40) {
            $h = substr($h, -40);
        }

        return $h;
    }

    private function normalizeLogContractAddressField(string $logAddressField): string
    {
        $h = strtolower(ltrim($logAddressField, '0x'));
        if (strlen($h) >= 42 && substr($h, 0, 2) === '41') {
            $h = substr($h, 2);
        }
        if (strlen($h) > 40) {
            $h = substr($h, -40);
        }

        return $h;
    }

    /**
     * HTTP POST helper
     */
    private function httpPost(string $url, array $data): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => $this->tronJsonHeaders(),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            $this->hy("HTTP错误", ['url' => $url, 'error' => $error]);
            return ['error' => $error];
        }

        return json_decode($response, true) ?: [];
    }

    /**
     * Local ECDSA signing using secp256k1 (replaces deprecated TronGrid gettransactionsign API)
     */
    private function signTransactionLocal(array $transaction): array
    {
        $txID = $transaction['txID'];
        $pk = str_replace('0x', '', $this->platformPrivateKey);

        $ec = new \Elliptic\EC('secp256k1');
        $key = $ec->keyFromPrivate($pk, 'hex');
        $signature = $key->sign($txID, ['canonical' => true]);

        $r = str_pad($signature->r->toString(16), 64, '0', STR_PAD_LEFT);
        $s = str_pad($signature->s->toString(16), 64, '0', STR_PAD_LEFT);
        $v = str_pad(dechex(27 + $signature->recoveryParam), 2, '0', STR_PAD_LEFT);

        $transaction['signature'] = [$r . $s . $v];
        return $transaction;
    }

    // ==================== 商户池 ====================

    public function lockFromMerchantPool(int $orderId, string $merchantAddress, string $buyerAddress, string $amount, int $feeRate = 0): array
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $param = $this->encodeUint($orderId)
            . $this->encodeAddress($merchantAddress)
            . $this->encodeAddress($buyerAddress)
            . $this->encodeUint($amountSun)
            . $this->encodeUint($feeRate);
        return $this->callContract('lockFromMerchantPool',
            'lockFromMerchantPool(uint256,address,address,uint256,uint256)',
            $param, 'lockFromMerchantPool');
    }

    public function releaseUSDT(int $orderId): array
    {
        $param = $this->encodeUint($orderId);
        return $this->callContract('releaseUSDT', 'releaseUSDT(uint256)', $param, 'releaseUSDT');
    }

    // ==================== 外汇池 ====================

    public function lockFromForexPool(int $orderId, string $forexPlatformAddress, string $merchantAddress, string $amount, int $feeRate = 0): array
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $param = $this->encodeUint($orderId)
            . $this->encodeAddress($forexPlatformAddress)
            . $this->encodeAddress($merchantAddress)
            . $this->encodeUint($amountSun)
            . $this->encodeUint($feeRate);
        return $this->callContract('lockFromForexPool',
            'lockFromForexPool(uint256,address,address,uint256,uint256)',
            $param, 'lockFromForexPool');
    }

    public function releaseToMerchant(int $orderId): array
    {
        $param = $this->encodeUint($orderId);
        return $this->callContract('releaseToMerchant', 'releaseToMerchant(uint256)', $param, 'releaseToMerchant');
    }

    // ==================== 订单管理 ====================

    public function cancelOrder(int $orderId): array
    {
        $param = $this->encodeUint($orderId);
        return $this->callContract('cancelOrder', 'cancelOrder(uint256)', $param, 'cancelOrder');
    }

    public function freezeOrder(int $orderId): array
    {
        $param = $this->encodeUint($orderId);
        return $this->callContract('freezeOrder', 'freezeOrder(uint256)', $param, 'freezeOrder');
    }

    public function executeArbitration(int $orderId, string $recipientAddress): array
    {
        $param = $this->encodeUint($orderId) . $this->encodeAddress($recipientAddress);
        return $this->callContract('executeArbitration',
            'executeArbitration(uint256,address)', $param, 'executeArbitration');
    }

    // ==================== 费率配置 ====================

    public function setDefaultFeeRate(int $rateBps): array
    {
        $param = $this->encodeUint($rateBps);
        return $this->callContract('setDefaultFeeRate', 'setDefaultFeeRate(uint256)', $param, 'setDefaultFeeRate');
    }

    public function setMerchantFeeRate(string $merchantAddress, int $rateBps): array
    {
        $param = $this->encodeAddress($merchantAddress) . $this->encodeUint($rateBps);
        return $this->callContract('setMerchantFeeRate',
            'setMerchantFeeRate(address,uint256)', $param, 'setMerchantFeeRate');
    }

    public function setFeeAddresses(string $platform, string $channel, string $business, string $forex): array
    {
        $param = $this->encodeAddress($platform) . $this->encodeAddress($channel)
            . $this->encodeAddress($business) . $this->encodeAddress($forex);
        return $this->callContract('setFeeAddresses',
            'setFeeAddresses(address,address,address,address)', $param, 'setFeeAddresses');
    }

    public function setFeeRatios(int $platform, int $channel, int $business, int $forex): array
    {
        $param = $this->encodeUint($platform) . $this->encodeUint($channel)
            . $this->encodeUint($business) . $this->encodeUint($forex);
        return $this->callContract('setFeeRatios',
            'setFeeRatios(uint256,uint256,uint256,uint256)', $param, 'setFeeRatios');
    }

    // ==================== 批量结算 ====================

    public function batchSettleFees(): array
    {
        return $this->callContract('batchSettleFees', 'batchSettleFees()', '', 'batchSettleFees');
    }

    // ==================== 查询 ====================

    private function decodeUint256(string $hex): string
    {
        $hex = ltrim($hex, '0');
        return $hex === '' ? '0' : gmp_strval(gmp_init($hex, 16));
    }

    private function decodeBool(string $hex): bool
    {
        return intval($hex, 16) !== 0;
    }

    public function getMerchantBalance(string $address): array
    {
        $this->hy('>>> getMerchantBalance', ['address' => $address]);
        try {
            if (!$this->escrowAddress) return ['total' => 0, 'locked' => 0, 'available' => 0, 'feeRate' => 0];
            $param = $this->encodeAddress($address);
            $result = $this->callConstant($this->escrowAddress, 'getMerchantInfo(address)', $param);
            if (empty($result[0])) {
                $this->hy('getMerchantBalance: 无返回数据');
                return ['total' => 0, 'locked' => 0, 'available' => 0, 'feeRate' => 0];
            }
            $hex = $result[0];
            $data = [
                'total'     => $this->decodeUint256(substr($hex, 0, 64)),
                'locked'    => $this->decodeUint256(substr($hex, 64, 64)),
                'available' => $this->decodeUint256(substr($hex, 128, 64)),
                'isActive'  => $this->decodeBool(substr($hex, 192, 64)),
                'violations'=> $this->decodeUint256(substr($hex, 256, 64)),
                'feeRate'   => $this->decodeUint256(substr($hex, 320, 64)),
            ];
            $this->hy('<<< getMerchantBalance 成功', $data);
            return $data;
        } catch (\Throwable $e) {
            $this->hy('<<< getMerchantBalance 失败', ['error' => $e->getMessage()]);
            return ['total' => 0, 'locked' => 0, 'available' => 0, 'feeRate' => 0];
        }
    }

    public function getOrderInfo(int $orderId): array
    {
        $this->hy('>>> getOrderInfo', ['orderId' => $orderId]);
        try {
            if (!$this->escrowAddress) return [];
            $param = $this->encodeUint($orderId);
            $result = $this->callConstant($this->escrowAddress, 'getOrderInfo(uint256)', $param);
            if (empty($result[0])) return [];
            $hex = $result[0];
            $data = [
                'merchant'  => $this->tron->hexString2Address('41' . substr($hex, 24, 40)),
                'buyer'     => $this->tron->hexString2Address('41' . substr($hex, 88, 40)),
                'amount'    => $this->decodeUint256(substr($hex, 128, 64)),
                'feeRate'   => $this->decodeUint256(substr($hex, 192, 64)),
                'orderType' => $this->decodeUint256(substr($hex, 256, 64)),
                'poolType'  => $this->decodeUint256(substr($hex, 320, 64)),
                'status'    => $this->decodeUint256(substr($hex, 384, 64)),
                'createdAt' => $this->decodeUint256(substr($hex, 448, 64)),
            ];
            $this->hy('<<< getOrderInfo 成功', $data);
            return $data;
        } catch (\Throwable $e) {
            $this->hy('<<< getOrderInfo 失败', ['error' => $e->getMessage()]);
            return [];
        }
    }

    public function getForexBalance(string $address): string
    {
        $this->hy('>>> getForexBalance', ['address' => $address]);
        try {
            if (!$this->escrowAddress) return '0';
            $param = $this->encodeAddress($address);
            $result = $this->callConstant($this->escrowAddress, 'forexPoolBalances(address)', $param);
            $val = isset($result[0]) ? $this->decodeUint256($result[0]) : '0';
            $this->hy('<<< getForexBalance', ['result' => $val]);
            return $val;
        } catch (\Throwable $e) {
            $this->hy('<<< getForexBalance 失败', ['error' => $e->getMessage()]);
            return '0';
        }
    }

    public function getPendingFees(): string
    {
        $this->hy('>>> getPendingFees');
        try {
            if (!$this->escrowAddress) return '0';
            $result = $this->callConstant($this->escrowAddress, 'pendingFees()', '');
            $val = isset($result[0]) ? $this->decodeUint256($result[0]) : '0';
            $this->hy('<<< getPendingFees', ['result' => $val]);
            return $val;
        } catch (\Throwable $e) {
            $this->hy('<<< getPendingFees 失败', ['error' => $e->getMessage()]);
            return '0';
        }
    }

    public function getContractBalance(): string
    {
        $this->hy('>>> getContractBalance');
        try {
            if (!$this->escrowAddress || !$this->usdtAddress) return '0';
            $param = $this->encodeAddress($this->escrowAddress);
            $result = $this->callConstant($this->usdtAddress, 'balanceOf(address)', $param);
            $val = isset($result[0]) ? $this->decodeUint256($result[0]) : '0';
            $this->hy('<<< getContractBalance', ['result' => $val]);
            return $val;
        } catch (\Throwable $e) {
            $this->hy('<<< getContractBalance 失败', ['error' => $e->getMessage()]);
            return '0';
        }
    }

    public function getUSDTBalance(string $address): string
    {
        $this->hy('>>> getUSDTBalance', ['address' => $address]);
        try {
            $param = $this->encodeAddress($address);
            $result = $this->callConstant($this->usdtAddress, 'balanceOf(address)', $param);
            $val = isset($result[0]) ? $this->decodeUint256($result[0]) : '0';
            $this->hy('<<< getUSDTBalance', ['result' => $val]);
            return $val;
        } catch (\Throwable $e) {
            $this->hy('<<< getUSDTBalance 失败', ['error' => $e->getMessage()]);
            return '0';
        }
    }

    public function getTRXBalance(string $address): string
    {
        $this->hy('>>> getTRXBalance', ['address' => $address]);
        try {
            $url = $this->apiUrl . '/wallet/getaccount';
            $body = ['address' => $this->addressToHex($address), 'visible' => false];
            $resp = $this->httpPost($url, $body);
            $balance = isset($resp['balance']) ? (string)$resp['balance'] : '0';
            $this->hy('<<< getTRXBalance', ['balance_sun' => $balance]);
            return $balance;
        } catch (\Throwable $e) {
            $this->hy('<<< getTRXBalance 失败', ['error' => $e->getMessage()]);
            return '0';
        }
    }

    // ==================== 链上交易验证 ====================

    /**
     * 验证 TRC20 USDT 转账交易
     * 通过 TronGrid API 查询交易信息，核对金额、收款地址、交易状态
     *
     * @return array{verified:bool, amount:string, from:string, to:string, status:string, error:?string}
     */
    public function verifyTrc20Transfer(string $txHash, string $expectedToAddress, string $expectedAmount): array
    {
        $this->hy('>>> verifyTrc20Transfer', [
            'txHash' => $txHash,
            'expectedTo' => $expectedToAddress,
            'expectedAmount' => $expectedAmount,
        ]);

        try {
            if ($this->isMock()) {
                $this->hy('MOCK verify: auto pass');
                return [
                    'verified' => true,
                    'amount' => $expectedAmount,
                    'from' => 'T_MOCK_FROM',
                    'to' => $expectedToAddress,
                    'status' => 'SUCCESS',
                    'error' => null,
                ];
            }

            // Step 1: 获取交易信息
            $url = $this->apiUrl . '/wallet/gettransactioninfobyid';
            $txInfo = $this->httpPost($url, ['value' => $txHash]);

            if (empty($txInfo) || !isset($txInfo['id'])) {
                return $this->verifyFail('交易不存在或尚未确认，请稍后重试');
            }

            // 检查交易是否成功（receipt.result == 'SUCCESS'）
            $receipt = $txInfo['receipt'] ?? [];
            $txResult = $receipt['result'] ?? 'UNKNOWN';
            if ($txResult !== 'SUCCESS') {
                return $this->verifyFail("交易状态异常: {$txResult}");
            }

            // Step 2: 在 log 中查找 TRC20 Transfer 事件
            $logs = $txInfo['log'] ?? [];
            $usdtHex = $this->contractHexForLogMatchFromBase58($this->usdtAddress);
            $transferTopic = 'ddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';

            $transferLog = null;
            foreach ($logs as $log) {
                $logAddr = $this->normalizeLogContractAddressField((string)($log['address'] ?? ''));
                $topics = $log['topics'] ?? [];
                $topic0 = isset($topics[0]) ? strtolower(ltrim((string)$topics[0], '0x')) : '';
                if (strlen($topic0) > 64) {
                    $topic0 = substr($topic0, -64);
                }
                if ($logAddr === $usdtHex && $topic0 === $transferTopic) {
                    $transferLog = $log;
                    break;
                }
            }

            if (!$transferLog) {
                $this->hy('verifyTrc20: 未匹配到 USDT Transfer log', [
                    'expect_usdt_hex20' => $usdtHex,
                    'api_url' => $this->apiUrl,
                    'usdt_config' => $this->usdtAddress,
                    'log_addresses' => array_map(function ($log) {
                        return $this->normalizeLogContractAddressField((string)($log['address'] ?? ''));
                    }, $logs),
                ]);

                return $this->verifyFail(
                    '未找到 USDT 转账记录（请确认：1) TRON_API_URL 与交易所在网络一致 2) TRON_USDT_ADDRESS 为该网络上的 USDT 合约 3) 本笔为 TRC20 转账）'
                );
            }

            // Step 3: 解析 from / to / amount
            $topics = $transferLog['topics'];
            $fromHex = '41' . substr($topics[1], 24);
            $toHex = '41' . substr($topics[2], 24);
            $dataHex = $transferLog['data'] ?? '0';
            $amountSun = hexdec($dataHex);
            $amountUsdt = bcdiv((string)$amountSun, '1000000', 6);

            $fromAddress = $this->tron->hexString2Address($fromHex);
            $toAddress = $this->tron->hexString2Address($toHex);

            $this->hy('链上解析结果', [
                'from' => $fromAddress,
                'to' => $toAddress,
                'amount' => $amountUsdt,
            ]);

            // Step 4: 验证收款地址
            if (strtolower($toAddress) !== strtolower($expectedToAddress)) {
                return $this->verifyFail("收款地址不匹配: 链上={$toAddress}, 期望={$expectedToAddress}");
            }

            // Step 5: 验证金额（允许 ±0.01 USDT 误差，全程用 bcmath）
            $diff = bcsub($amountUsdt, (string)$expectedAmount, 6);
            $absDiff = bccomp($diff, '0', 6) >= 0 ? $diff : bcsub('0', $diff, 6);
            if (bccomp($absDiff, '0.01', 6) > 0) {
                return $this->verifyFail("金额不匹配: 链上={$amountUsdt}, 申报={$expectedAmount}");
            }

            $this->hy('<<< verifyTrc20Transfer 验证通过');
            return [
                'verified' => true,
                'amount' => $amountUsdt,
                'from' => $fromAddress,
                'to' => $toAddress,
                'status' => 'SUCCESS',
                'error' => null,
            ];

        } catch (\Throwable $e) {
            $this->hy('<<< verifyTrc20Transfer 异常', ['error' => $e->getMessage()]);
            return $this->verifyFail('验证异常: ' . $e->getMessage());
        }
    }

    private function verifyFail(string $error): array
    {
        return [
            'verified' => false,
            'amount' => '0',
            'from' => '',
            'to' => '',
            'status' => 'FAILED',
            'error' => $error,
        ];
    }

    // ==================== 充值合约 ====================

    // ==================== 自定义签名者的合约调用 ====================

    /**
     * Call contract with a custom owner address + private key (for forex platform wallets)
     */
    private function callContractAs(
        string $ownerAddress,
        string $ownerPrivateKey,
        string $method,
        string $functionSelector,
        string $parameter,
        string $logTag,
        string $contractAddress = null
    ): array {
        $targetContract = $contractAddress ?: $this->escrowAddress;
        $this->hy(">>> callContractAs: {$method}", [
            'owner' => $ownerAddress,
            'contract' => $targetContract,
        ]);

        try {
            if ($this->isMock()) {
                $hash = $this->mockTxHash();
                $this->hy("MOCK成功: {$method}", ['tx' => $hash]);
                return $this->ok($hash);
            }

            $url = $this->apiUrl . '/wallet/triggersmartcontract';
            $body = [
                'owner_address' => $this->addressToHex($ownerAddress),
                'contract_address' => $this->addressToHex($targetContract),
                'function_selector' => $functionSelector,
                'parameter' => $parameter,
                'fee_limit' => 150000000,
                'call_value' => 0,
            ];

            $resp = $this->httpPost($url, $body);
            if (!isset($resp['transaction'])) {
                throw new \Exception('No transaction in response: ' . json_encode($resp));
            }

            $transaction = $resp['transaction'];
            $signed = $this->signTransactionWith($transaction, $ownerPrivateKey);

            $broadcastResp = $this->httpPost($this->apiUrl . '/wallet/broadcasttransaction', $signed);
            if (!isset($broadcastResp['result']) || $broadcastResp['result'] !== true) {
                throw new \Exception('Broadcast failed: ' . json_encode($broadcastResp));
            }

            $txid = $transaction['txID'] ?? '';
            $this->hy("<<< 成功: {$method}", ['tx' => $txid]);
            Log::info("TRON {$logTag} ok", ['tx' => $txid]);
            return $this->ok($txid);

        } catch (\Throwable $e) {
            $this->hy("<<< 失败: {$method}", ['error' => $e->getMessage()]);
            Log::error("TRON {$logTag} failed", ['error' => $e->getMessage()]);
            return $this->fail($e->getMessage());
        }
    }

    /**
     * Sign a transaction with a specified private key
     */
    private function signTransactionWith(array $transaction, string $privateKey): array
    {
        $txID = $transaction['txID'];
        $pk = str_replace('0x', '', $privateKey);

        $ec = new \Elliptic\EC('secp256k1');
        $key = $ec->keyFromPrivate($pk, 'hex');
        $signature = $key->sign($txID, ['canonical' => true]);

        $r = str_pad($signature->r->toString(16), 64, '0', STR_PAD_LEFT);
        $s = str_pad($signature->s->toString(16), 64, '0', STR_PAD_LEFT);
        $v = str_pad(dechex(27 + $signature->recoveryParam), 2, '0', STR_PAD_LEFT);

        $transaction['signature'] = [$r . $s . $v];
        return $transaction;
    }

    // ==================== 外汇池充值 ====================

    public function approveForexToEscrow(string $forexAddress, string $forexPrivateKey, string $amount): array
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $this->hy('>>> approveForexToEscrow', ['forex' => $forexAddress, 'amount' => $amount]);

        $param = $this->encodeAddress($this->escrowAddress) . $this->encodeUint($amountSun);
        return $this->callContractAs(
            $forexAddress, $forexPrivateKey,
            'approve(forex)',
            'approve(address,uint256)',
            $param,
            'approveForexToEscrow',
            $this->usdtAddress
        );
    }

    public function depositForexPool(string $forexAddress, string $forexPrivateKey, string $amount): array
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $this->hy('>>> depositForexPool', ['forex' => $forexAddress, 'amount' => $amount]);

        $param = $this->encodeUint($amountSun);
        return $this->callContractAs(
            $forexAddress, $forexPrivateKey,
            'depositForex',
            'depositForex(uint256)',
            $param,
            'depositForexPool'
        );
    }

    // ==================== 商户池充值 ====================

    public function approveUsdtToEscrow(string $amount): array
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $this->hy('>>> approveUsdtToEscrow', ['amount' => $amount, 'sun' => $amountSun]);

        $param = $this->encodeAddress($this->escrowAddress) . $this->encodeUint($amountSun);
        return $this->callContract(
            'approve',
            'approve(address,uint256)',
            $param,
            'approveUsdtToEscrow',
            $this->usdtAddress
        );
    }

    public function depositMerchantPool(string $amount): array
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $this->hy('>>> depositMerchantPool', ['amount' => $amount, 'sun' => $amountSun]);

        $param = $this->encodeUint($amountSun);
        return $this->callContract(
            'depositMerchant',
            'depositMerchant(uint256)',
            $param,
            'depositMerchantPool'
        );
    }

    // ==================== 转账 ====================

    public function transferUsdt(string $toAddress, string $amount): string
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $this->hy('>>> transferUsdt', ['to' => $toAddress, 'amount' => $amount, 'sun' => $amountSun]);

        if ($this->isMock()) {
            $hash = $this->mockTxHash();
            $this->hy('transferUsdt MOCK', ['tx' => $hash]);
            return $hash;
        }

        $param = $this->encodeAddress($toAddress) . $this->encodeUint($amountSun);
        $result = $this->callContract('transfer', 'transfer(address,uint256)', $param, 'transferUsdt', $this->usdtAddress);

        if (!$result['success']) {
            throw new \Exception('transferUsdt failed: ' . $result['error']);
        }

        return $result['txHash'];
    }

    public function transferUsdtFrom(string $fromAddress, string $fromPrivateKey, string $toAddress, string $amount): string
    {
        $amountSun = bcmul($amount, '1000000', 0);
        $this->hy('>>> transferUsdtFrom', ['from' => $fromAddress, 'to' => $toAddress, 'amount' => $amount]);

        if ($this->isMock()) {
            $hash = $this->mockTxHash();
            $this->hy('transferUsdtFrom MOCK', ['tx' => $hash]);
            return $hash;
        }

        $param = $this->encodeAddress($toAddress) . $this->encodeUint($amountSun);
        $result = $this->callContractAs(
            $fromAddress, $fromPrivateKey,
            'transfer', 'transfer(address,uint256)', $param,
            'transferUsdtFrom', $this->usdtAddress
        );

        if (!$result['success']) {
            throw new \Exception('transferUsdtFrom failed: ' . $result['error']);
        }

        return $result['txHash'];
    }
}
