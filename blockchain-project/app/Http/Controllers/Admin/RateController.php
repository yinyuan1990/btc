<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\RateService;
use Illuminate\Http\Request;

class RateController extends Controller
{
    protected RateService $rateService;

    public function __construct(RateService $rateService)
    {
        $this->rateService = $rateService;
    }

    /**
     * 获取当前汇率
     */
    public function getCurrent()
    {
        try {
            $rate = $this->rateService->getCurrentRate();

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => $rate
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '获取汇率失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 强制更新汇率
     */
    public function forceUpdate()
    {
        try {
            $rate = $this->rateService->forceUpdate();

            return response()->json([
                'code' => 0,
                'message' => '汇率更新成功',
                'data' => $rate
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '汇率更新失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }

    /**
     * 计算金额
     */
    public function calculate(Request $request)
    {
        $request->validate([
            'amount' => 'required|numeric|min:0',
            'type' => 'required|in:usdt_to_cny,cny_to_usdt',
        ]);

        try {
            $amount = (string)$request->amount;
            
            if ($request->type === 'usdt_to_cny') {
                $result = $this->rateService->calculateCnyAmount($amount);
                $data = [
                    'usdt_amount' => $amount,
                    'cny_amount' => $result,
                ];
            } else {
                $result = $this->rateService->calculateUsdtAmount($amount);
                $data = [
                    'cny_amount' => $amount,
                    'usdt_amount' => $result,
                ];
            }

            $rate = $this->rateService->getCurrentRate();
            $data['rate'] = $rate['final_rate'];

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => $data
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '计算失败: ' . $e->getMessage(),
                'data' => null
            ], 500);
        }
    }
}
