<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Escrow\OtcMerchant;
use App\Models\Escrow\MerchantWithdraw;
use App\Services\MerchantBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 承兑商提现控制器
 */
class MerchantWithdrawController extends Controller
{
    private $balanceService;

    public function __construct(MerchantBalanceService $balanceService)
    {
        $this->balanceService = $balanceService;
    }

    /**
     * 获取可提现余额
     */
    public function getWithdrawableBalance()
    {
        try {
            $user = Auth::user();

            $merchant = OtcMerchant::where('user_id', $user->user_id)->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 400,
                    'message' => '您还不是承兑商',
                ], 400);
            }

            // 同步最新余额
            $this->balanceService->syncBalance($merchant);
            $merchant->refresh();

            return response()->json([
                'code' => 200,
                'message' => 'success',
                'data' => [
                    'total_balance' => $merchant->contract_balance,
                    'locked_balance' => $merchant->contract_locked_balance,
                    'available_balance' => $merchant->contract_available_balance,
                    'can_withdraw' => $merchant->contract_available_balance > 0,
                    'wallet_address' => $merchant->wallet_address,
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('获取可提现余额失败', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '获取余额失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 创建提现记录（前端调用合约前）
     */
    public function createWithdrawRecord(Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:10',
        ]);

        try {
            DB::beginTransaction();

            $user = Auth::user();

            $merchant = OtcMerchant::where('user_id', $user->user_id)->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 400,
                    'message' => '您还不是承兑商',
                ], 400);
            }

            // 同步余额
            $this->balanceService->syncBalance($merchant);
            $merchant->refresh();

            // 检查可用余额
            if ($merchant->contract_available_balance < $validated['amount']) {
                return response()->json([
                    'code' => 400,
                    'message' => '可用余额不足',
                    'data' => [
                        'available' => $merchant->contract_available_balance,
                        'required' => $validated['amount'],
                    ]
                ], 400);
            }

            // 创建提现记录
            $withdraw = MerchantWithdraw::create([
                'merchant_id' => $merchant->merchant_id,
                'amount' => $validated['amount'],
                'wallet_address' => $merchant->wallet_address,
                'status' => 'pending', // 等待前端调用合约
                'created_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'code' => 200,
                'message' => '提现记录创建成功，请在钱包中确认交易',
                'data' => [
                    'withdraw_id' => $withdraw->id,
                    'amount' => $withdraw->amount,
                    'contract_address' => config('blockchain.escrow_contract_address'),
                ]
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('创建提现记录失败', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '创建失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 确认提现（前端调用合约后）
     */
    public function confirmWithdraw(Request $request, $withdrawId)
    {
        $validated = $request->validate([
            'tx_hash' => 'required|string',
        ]);

        try {
            $withdraw = MerchantWithdraw::findOrFail($withdrawId);

            if ($withdraw->status !== 'pending') {
                return response()->json([
                    'code' => 400,
                    'message' => '提现记录状态异常',
                ], 400);
            }

            // 更新提现记录
            $withdraw->update([
                'tx_hash' => $validated['tx_hash'],
                'status' => 'processing',
                'processed_at' => now(),
            ]);

            // 同步余额
            $merchant = $withdraw->merchant;
            $this->balanceService->syncBalance($merchant);

            return response()->json([
                'code' => 200,
                'message' => '提现处理中，请等待区块链确认',
                'data' => [
                    'tx_hash' => $validated['tx_hash'],
                    'bscscan_url' => 'https://testnet.bscscan.com/tx/' . $validated['tx_hash'],
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('确认提现失败', [
                'withdraw_id' => $withdrawId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '确认失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 提现记录列表
     */
    public function list(Request $request)
    {
        try {
            $user = Auth::user();

            $merchant = OtcMerchant::where('user_id', $user->user_id)->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 400,
                    'message' => '您还不是承兑商',
                ], 400);
            }

            $page = $request->input('page', 1);
            $pageSize = $request->input('page_size', 20);

            $withdraws = MerchantWithdraw::where('merchant_id', $merchant->merchant_id)
                ->orderBy('created_at', 'desc')
                ->paginate($pageSize);

            return response()->json([
                'code' => 200,
                'message' => 'success',
                'data' => $withdraws,
            ]);

        } catch (\Exception $e) {
            Log::error('获取提现记录失败', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '获取失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 取消挂单（释放锁定的余额）
     */
    public function cancelListing(Request $request, $listingId)
    {
        try {
            $user = Auth::user();

            $merchant = OtcMerchant::where('user_id', $user->user_id)->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 400,
                    'message' => '您还不是承兑商',
                ], 400);
            }

            $listing = \App\Models\Escrow\OtcListing::where('listing_id', $listingId)
                ->where('merchant_id', $merchant->merchant_id)
                ->first();

            if (!$listing) {
                return response()->json([
                    'code' => 404,
                    'message' => '挂单不存在',
                ], 404);
            }

            if ($listing->status !== 'active') {
                return response()->json([
                    'code' => 400,
                    'message' => '挂单状态异常，无法取消',
                ], 400);
            }

            // 取消挂单
            $listing->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            // 注意：取消挂单不会立即释放余额
            // 余额只有在没有进行中的订单时才是可用的
            // 如果有订单正在进行，余额会被锁定直到订单完成或取消

            return response()->json([
                'code' => 200,
                'message' => '挂单已取消',
                'data' => [
                    'listing_id' => $listing->listing_id,
                    'note' => '如果有进行中的订单，余额会在订单完成后自动释放',
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('取消挂单失败', [
                'listing_id' => $listingId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '取消失败：' . $e->getMessage(),
            ], 500);
        }
    }
}
