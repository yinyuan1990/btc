<?php

namespace App\Services\Escrow;

use App\Models\Escrow\OrderProof;
use App\Models\Escrow\EscrowOrder;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

/**
 * 银行凭证自动校验服务
 * 
 * 支持多种银行API对接方案：
 * 1. 银行企业网银API（推荐）
 * 2. 第三方支付平台API（如支付宝、微信）
 * 3. 银行回单OCR识别
 */
class BankVerifyService
{
    protected Client $client;
    protected EscrowOrderService $orderService;

    public function __construct(EscrowOrderService $orderService)
    {
        $this->client = new Client(['timeout' => 30]);
        $this->orderService = $orderService;
    }

    /**
     * 自动校验付款凭证
     * 
     * @param OrderProof $proof 凭证记录
     * @return array ['verified' => bool, 'message' => string, 'data' => array]
     */
    public function verifyProof(OrderProof $proof): array
    {
        $order = $proof->order;

        if (!$order) {
            return [
                'verified' => false,
                'message' => '订单不存在',
            ];
        }

        // 根据支付方式选择验证方法
        $paymentMethod = $order->payment_method ?? 'bank';

        switch ($paymentMethod) {
            case 'bank':
                return $this->verifyBankTransfer($proof, $order);
            case 'alipay':
                return $this->verifyAlipay($proof, $order);
            case 'wechat':
                return $this->verifyWechat($proof, $order);
            default:
                return [
                    'verified' => false,
                    'message' => '不支持的支付方式',
                ];
        }
    }

    /**
     * 方案1：银行转账验证（企业网银API）
     * 
     * 需要配置：
     * - BANK_API_URL: 银行API地址
     * - BANK_API_KEY: API密钥
     * - BANK_CERT_PATH: 证书路径
     * - BANK_ACCOUNT: 平台收款账号
     */
    protected function verifyBankTransfer(OrderProof $proof, EscrowOrder $order): array
    {
        try {
            $bankApiUrl = config('escrow.bank.api_url');
            $bankApiKey = config('escrow.bank.api_key');
            $bankAccount = config('escrow.bank.account');

            if (!$bankApiUrl || !$bankApiKey) {
                // 如果未配置银行API，使用OCR识别方案
                return $this->verifyByOCR($proof, $order);
            }

            // 调用银行API查询转账记录
            // 示例：工商银行企业网银API
            $response = $this->client->post($bankApiUrl . '/query/transfer', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $bankApiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'account' => $bankAccount,
                    'start_date' => $order->created_at->format('Y-m-d'),
                    'end_date' => now()->format('Y-m-d'),
                    'amount' => $order->cny_amount,
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            if (isset($result['code']) && $result['code'] === '0000') {
                $transactions = $result['data']['transactions'] ?? [];

                // 匹配转账记录
                foreach ($transactions as $transaction) {
                    if ($this->matchTransaction($transaction, $order)) {
                        Log::info('银行API验证成功', [
                            'order_id' => $order->id,
                            'transaction' => $transaction,
                        ]);

                        // 自动审核通过
                        $this->autoApproveProof($proof);

                        return [
                            'verified' => true,
                            'message' => '银行转账验证成功',
                            'data' => $transaction,
                        ];
                    }
                }

                return [
                    'verified' => false,
                    'message' => '未找到匹配的转账记录',
                ];
            }

            return [
                'verified' => false,
                'message' => $result['message'] ?? '银行API调用失败',
            ];
        } catch (\Exception $e) {
            Log::error('银行API验证失败', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            // 降级到OCR识别
            return $this->verifyByOCR($proof, $order);
        }
    }

    /**
     * 方案2：支付宝转账验证
     * 
     * 需要配置支付宝企业账户API
     */
    protected function verifyAlipay(OrderProof $proof, EscrowOrder $order): array
    {
        try {
            $alipayAppId = config('escrow.alipay.app_id');
            $alipayPrivateKey = config('escrow.alipay.private_key');

            if (!$alipayAppId || !$alipayPrivateKey) {
                return $this->verifyByOCR($proof, $order);
            }

            // 调用支付宝API查询转账记录
            // 使用支付宝SDK
            // $aop = new AopClient();
            // $request = new AlipayFundTransOrderQueryRequest();
            // ...

            // 这里简化处理，实际需要集成支付宝SDK
            Log::info('支付宝验证待实现', ['order_id' => $order->id]);

            return [
                'verified' => false,
                'message' => '支付宝验证功能待实现',
            ];
        } catch (\Exception $e) {
            Log::error('支付宝验证失败', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'verified' => false,
                'message' => '支付宝验证失败',
            ];
        }
    }

    /**
     * 方案3：微信转账验证
     */
    protected function verifyWechat(OrderProof $proof, EscrowOrder $order): array
    {
        // 类似支付宝，需要对接微信支付API
        return [
            'verified' => false,
            'message' => '微信验证功能待实现',
        ];
    }

    /**
     * 方案4：OCR识别银行回单（降级方案）
     * 
     * 使用阿里云、腾讯云、百度云等OCR服务识别银行转账截图
     */
    protected function verifyByOCR(OrderProof $proof, EscrowOrder $order): array
    {
        try {
            $ocrApiUrl = config('escrow.ocr.api_url');
            $ocrApiKey = config('escrow.ocr.api_key');

            if (!$ocrApiUrl || !$ocrApiKey) {
                return [
                    'verified' => false,
                    'message' => 'OCR服务未配置，需要人工审核',
                ];
            }

            // 调用OCR API识别凭证图片
            // 示例：阿里云OCR
            $response = $this->client->post($ocrApiUrl, [
                'headers' => [
                    'Authorization' => 'APPCODE ' . $ocrApiKey,
                    'Content-Type' => 'application/json',
                ],
                'json' => [
                    'image' => $proof->file_url,
                    'configure' => json_encode(['min_size' => 5]),
                ],
            ]);

            $result = json_decode($response->getBody()->getContents(), true);

            if (isset($result['success']) && $result['success']) {
                $ocrData = $result['data'] ?? [];

                // 提取关键信息：金额、账号、时间
                $extractedAmount = $this->extractAmount($ocrData);
                $extractedAccount = $this->extractAccount($ocrData);

                // 验证金额是否匹配
                if ($this->matchAmount($extractedAmount, $order->cny_amount)) {
                    Log::info('OCR验证成功', [
                        'order_id' => $order->id,
                        'extracted_amount' => $extractedAmount,
                        'order_amount' => $order->cny_amount,
                    ]);

                    // 自动审核通过
                    $this->autoApproveProof($proof);

                    return [
                        'verified' => true,
                        'message' => 'OCR识别验证成功',
                        'data' => [
                            'amount' => $extractedAmount,
                            'account' => $extractedAccount,
                        ],
                    ];
                }

                return [
                    'verified' => false,
                    'message' => '金额不匹配，需要人工审核',
                    'data' => [
                        'extracted_amount' => $extractedAmount,
                        'order_amount' => $order->cny_amount,
                    ],
                ];
            }

            return [
                'verified' => false,
                'message' => 'OCR识别失败，需要人工审核',
            ];
        } catch (\Exception $e) {
            Log::error('OCR验证失败', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'verified' => false,
                'message' => 'OCR验证失败，需要人工审核',
            ];
        }
    }

    /**
     * 匹配银行转账记录
     */
    protected function matchTransaction(array $transaction, EscrowOrder $order): bool
    {
        // 金额匹配（允许0.01误差）
        $amountMatch = abs($transaction['amount'] - $order->cny_amount) < 0.01;

        // 时间匹配（订单创建后的转账）
        $timeMatch = strtotime($transaction['time']) >= $order->created_at->timestamp;

        return $amountMatch && $timeMatch;
    }

    /**
     * 从OCR结果中提取金额
     */
    protected function extractAmount(array $ocrData): ?float
    {
        $text = $ocrData['text'] ?? '';

        // 匹配金额模式：¥123.45 或 123.45元
        if (preg_match('/[¥￥]?\s*(\d+(?:,\d{3})*(?:\.\d{2})?)\s*元?/', $text, $matches)) {
            $amount = str_replace(',', '', $matches[1]);
            return (float) $amount;
        }

        return null;
    }

    /**
     * 从OCR结果中提取账号
     */
    protected function extractAccount(array $ocrData): ?string
    {
        $text = $ocrData['text'] ?? '';

        // 匹配银行账号模式
        if (preg_match('/(\d{16,19})/', $text, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * 金额匹配（允许小误差）
     */
    protected function matchAmount(?float $extracted, string $expected): bool
    {
        if ($extracted === null) {
            return false;
        }

        return abs($extracted - (float) $expected) < 0.01;
    }

    /**
     * 自动审核通过凭证
     */
    protected function autoApproveProof(OrderProof $proof): void
    {
        $proof->status = OrderProof::STATUS_APPROVED;
        $proof->review_reason = '自动验证通过';
        $proof->reviewed_by = 0; // 系统自动审核
        $proof->reviewed_at = now();
        $proof->save();

        // 自动释放订单
        $order = $proof->order;
        if ($order && $order->status === EscrowOrder::STATUS_PAID) {
            try {
                $this->orderService->releaseOrder($order->id);
                Log::info('自动释放订单成功', ['order_id' => $order->id]);
            } catch (\Exception $e) {
                Log::error('自动释放订单失败', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
