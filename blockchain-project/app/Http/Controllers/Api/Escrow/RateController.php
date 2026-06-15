<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Services\Escrow\RateConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RateController extends Controller
{
    protected RateConfigService $rateService;

    public function __construct(RateConfigService $rateService)
    {
        $this->rateService = $rateService;
    }

    /**
     * 获取汇率（新版：从管理端配置读取）
     * GET /api/escrow/rate/current
     */
    public function getCurrentRate(Request $request): JsonResponse
    {
        try {
            $merchantId = $request->get('merchant_id');
            $paymentMethod = $request->get('payment_method');

            $rate = $this->rateService->getRate($merchantId, $paymentMethod);

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'baseRate' => $rate['base_rate'],
                    'buyRate' => $rate['buy_rate'],
                    'sellRate' => $rate['sell_rate'],
                    'isMerchantRate' => $rate['is_merchant_rate'] ?? false,
                    'updatedAt' => $rate['updated_at'],
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取汇率失败: ' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    /**
     * 获取OKX汇率（旧版：保留兼容）
     * GET /api/escrow/rate/okx
     */
    public function getOkxRate(): JsonResponse
    {
        // 重定向到新的汇率接口
        return $this->getCurrentRate(request());
    }
}
