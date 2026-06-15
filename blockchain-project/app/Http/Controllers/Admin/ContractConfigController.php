<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class ContractConfigController extends Controller
{
    private function hy(string $msg, array $data = []): void
    {
        $time = date('Y-m-d H:i:s');
        $line = "[{$time}] [AdminContract] {$msg}";
        if ($data) {
            $line .= ' | ' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $line .= "\n";
        @file_put_contents(storage_path('logs/hy.log'), $line, FILE_APPEND | LOCK_EX);
    }

    private function blockchain()
    {
        return BlockchainServiceFactory::create();
    }

    /**
     * 获取合约概览（余额、待结算手续费等）
     */
    public function overview()
    {
        $this->hy('>>> overview 请求');
        try {
            $bc = $this->blockchain();
            $platformAddr = config('blockchain.tron.platform_address');
            $escrowAddr = config('blockchain.tron.escrow_address');
            $data = [
                'escrow_address'       => $escrowAddr,
                'platform_address'     => $platformAddr,
                'usdt_address'         => config('blockchain.tron.usdt_address'),
                'chain'                => config('blockchain.chain'),
                'contract_balance'     => $bc->getContractBalance(),
                'pending_fees'         => $bc->getPendingFees(),
                'platform_usdt'        => $bc->getUSDTBalance($platformAddr),
                'platform_trx'         => $bc->getTRXBalance($platformAddr),
                'contract_trx'         => $bc->getTRXBalance($escrowAddr),
            ];
            $this->hy('<<< overview 成功', $data);
            return response()->json(['code' => 0, 'message' => 'success', 'data' => $data]);
        } catch (\Exception $e) {
            $this->hy('<<< overview 失败', ['error' => $e->getMessage()]);
            return response()->json(['code' => 500, 'message' => $e->getMessage()]);
        }
    }

    /**
     * 设置默认手续费率
     */
    public function setDefaultFeeRate(Request $request)
    {
        $this->hy('>>> setDefaultFeeRate', $request->all());
        $v = Validator::make($request->all(), [
            'rate_bps' => 'required|integer|min:0|max:1000',
        ]);
        if ($v->fails()) return response()->json(['code' => 400, 'message' => $v->errors()->first()]);

        $result = $this->blockchain()->setDefaultFeeRate($request->rate_bps);
        $this->hy('<<< setDefaultFeeRate', $result);
        return response()->json([
            'code' => $result['success'] ? 0 : 500,
            'message' => $result['success'] ? '默认费率已更新' : $result['error'],
            'data' => ['txHash' => $result['txHash'] ?? null],
        ]);
    }

    /**
     * 设置单个商户费率
     */
    public function setMerchantFeeRate(Request $request)
    {
        $v = Validator::make($request->all(), [
            'merchant_address' => 'required|string',
            'rate_bps' => 'required|integer|min:0|max:1000',
        ]);
        if ($v->fails()) return response()->json(['code' => 400, 'message' => $v->errors()->first()]);

        $result = $this->blockchain()->setMerchantFeeRate($request->merchant_address, $request->rate_bps);
        return response()->json([
            'code' => $result['success'] ? 0 : 500,
            'message' => $result['success'] ? '商户费率已更新' : $result['error'],
            'data' => ['txHash' => $result['txHash'] ?? null],
        ]);
    }

    /**
     * 设置四方分润地址
     */
    public function setFeeAddresses(Request $request)
    {
        $v = Validator::make($request->all(), [
            'platform' => 'required|string',
            'channel'  => 'required|string',
            'business' => 'required|string',
            'forex'    => 'required|string',
        ]);
        if ($v->fails()) return response()->json(['code' => 400, 'message' => $v->errors()->first()]);

        $result = $this->blockchain()->setFeeAddresses(
            $request->platform, $request->channel, $request->business, $request->forex
        );
        return response()->json([
            'code' => $result['success'] ? 0 : 500,
            'message' => $result['success'] ? '分润地址已更新' : $result['error'],
            'data' => ['txHash' => $result['txHash'] ?? null],
        ]);
    }

    /**
     * 设置四方分润比例
     */
    public function setFeeRatios(Request $request)
    {
        $v = Validator::make($request->all(), [
            'platform' => 'required|integer|min:0',
            'channel'  => 'required|integer|min:0',
            'business' => 'required|integer|min:0',
            'forex'    => 'required|integer|min:0',
        ]);
        if ($v->fails()) return response()->json(['code' => 400, 'message' => $v->errors()->first()]);

        $total = $request->platform + $request->channel + $request->business + $request->forex;
        if ($total !== 10000) {
            return response()->json(['code' => 400, 'message' => '四方比例之和必须等于10000']);
        }

        $result = $this->blockchain()->setFeeRatios(
            $request->platform, $request->channel, $request->business, $request->forex
        );
        return response()->json([
            'code' => $result['success'] ? 0 : 500,
            'message' => $result['success'] ? '分润比例已更新' : $result['error'],
            'data' => ['txHash' => $result['txHash'] ?? null],
        ]);
    }

    /**
     * 手动触发批量结算手续费
     */
    public function batchSettleFees()
    {
        $this->hy('>>> batchSettleFees 手动触发');
        $result = $this->blockchain()->batchSettleFees();
        $this->hy('<<< batchSettleFees', $result);
        return response()->json([
            'code' => $result['success'] ? 0 : 500,
            'message' => $result['success'] ? '手续费批量结算成功' : $result['error'],
            'data' => ['txHash' => $result['txHash'] ?? null],
        ]);
    }

    /**
     * 查询商户链上信息
     */
    public function getMerchantOnChain(Request $request)
    {
        $v = Validator::make($request->all(), ['address' => 'required|string']);
        if ($v->fails()) return response()->json(['code' => 400, 'message' => $v->errors()->first()]);

        $data = $this->blockchain()->getMerchantBalance($request->address);
        return response()->json(['code' => 0, 'message' => 'success', 'data' => $data]);
    }

    /**
     * 查询链上订单信息
     */
    public function getOrderOnChain($orderId)
    {
        $data = $this->blockchain()->getOrderInfo((int)$orderId);
        return response()->json(['code' => 0, 'message' => 'success', 'data' => $data]);
    }

    /**
     * 查询外汇池余额
     */
    public function getForexBalance(Request $request)
    {
        $v = Validator::make($request->all(), ['address' => 'required|string']);
        if ($v->fails()) return response()->json(['code' => 400, 'message' => $v->errors()->first()]);

        $balance = $this->blockchain()->getForexBalance($request->address);
        return response()->json(['code' => 0, 'message' => 'success', 'data' => ['balance' => $balance]]);
    }
}
