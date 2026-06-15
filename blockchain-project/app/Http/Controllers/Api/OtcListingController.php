<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Escrow\OtcListing;
use App\Models\Escrow\OtcMerchant;
use App\Services\MerchantBalanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 承兑商挂单控制器
 */
class OtcListingController extends Controller
{
    private $balanceService;

    public function __construct(MerchantBalanceService $balanceService)
    {
        $this->balanceService = $balanceService;
    }

    /**
     * 创建挂单（承兑商发布卖单）
     */
    public function create(Request $request)
    {
        $validated = $request->validate([
            'type' => 'required|in:buy,sell',
            'usdt_amount' => 'required|numeric|min:10',
            'price' => 'required|numeric|min:0',
            'min_amount' => 'required|numeric|min:10',
            'max_amount' => 'required|numeric',
            'payment_methods' => 'required|array',
        ]);

        try {
            DB::beginTransaction();

            $user = Auth::user();

            // 检查是否是承兑商
            $merchant = OtcMerchant::where('user_id', $user->user_id)
                ->where('status', 1)
                ->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 400,
                    'message' => '您还不是承兑商',
                ], 400);
            }

            // 如果是卖单（承兑商卖USDT = 用户买USDT）
            if ($validated['type'] === 'sell') {
                // 检查合约中的可用余额
                $availableBalance = $this->balanceService->getAvailableBalance($merchant);

                if ($availableBalance < $validated['usdt_amount']) {
                    return response()->json([
                        'code' => 400,
                        'message' => '可用余额不足',
                        'data' => [
                            'available_balance' => $availableBalance,
                            'required_amount' => $validated['usdt_amount'],
                            'shortage' => $validated['usdt_amount'] - $availableBalance,
                        ]
                    ], 400);
                }
            }

            // 创建挂单
            $listing = OtcListing::create([
                'merchant_id' => $merchant->merchant_id,
                'type' => $validated['type'],
                'usdt_amount' => $validated['usdt_amount'],
                'remaining_amount' => $validated['usdt_amount'],
                'price' => $validated['price'],
                'min_amount' => $validated['min_amount'],
                'max_amount' => $validated['max_amount'],
                'payment_methods' => json_encode($validated['payment_methods']),
                'status' => 'active',
            ]);

            DB::commit();

            Log::info('创建挂单成功', [
                'listing_id' => $listing->listing_id,
                'merchant_id' => $merchant->merchant_id,
                'type' => $validated['type'],
                'amount' => $validated['usdt_amount'],
            ]);

            return response()->json([
                'code' => 200,
                'message' => '挂单成功',
                'data' => $listing,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('创建挂单失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '挂单失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 获取挂单列表
     */
    public function list(Request $request)
    {
        $type = $request->input('type', 'sell'); // sell=用户买, buy=用户卖
        $page = $request->input('page', 1);
        $pageSize = $request->input('page_size', 20);

        $query = OtcListing::with(['merchant.user'])
            ->where('status', 'active')
            ->where('type', $type)
            ->where('remaining_amount', '>', 0);

        // 如果是卖单，只显示有足够余额的承兑商
        if ($type === 'sell') {
            $query->whereHas('merchant', function ($q) {
                $q->where('contract_available_balance', '>', 0);
            });
        }

        $listings = $query->orderBy('price', $type === 'sell' ? 'asc' : 'desc')
            ->paginate($pageSize);

        // 附加实时余额信息
        foreach ($listings as $listing) {
            if ($listing->type === 'sell') {
                $listing->merchant_available_balance = $listing->merchant->contract_available_balance;
                $listing->can_trade = $listing->merchant->contract_available_balance >= $listing->min_amount;
            }
        }

        return response()->json([
            'code' => 200,
            'message' => 'success',
            'data' => $listings,
        ]);
    }

    /**
     * 获取承兑商余额信息
     */
    public function getBalance()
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
                    'wallet_address' => $merchant->wallet_address,
                    'contract_balance' => $merchant->contract_balance,
                    'contract_locked_balance' => $merchant->contract_locked_balance,
                    'contract_available_balance' => $merchant->contract_available_balance,
                    'balance_synced_at' => $merchant->balance_synced_at,
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('获取余额失败', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '获取余额失败：' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * 绑定钱包地址
     */
    public function bindWallet(Request $request)
    {
        $validated = $request->validate([
            'wallet_address' => 'required|string|regex:/^0x[a-fA-F0-9]{40}$/',
        ]);

        try {
            $user = Auth::user();

            $merchant = OtcMerchant::where('user_id', $user->user_id)->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 400,
                    'message' => '您还不是承兑商',
                ], 400);
            }

            // 检查地址是否已被使用
            $exists = OtcMerchant::where('wallet_address', $validated['wallet_address'])
                ->where('merchant_id', '!=', $merchant->merchant_id)
                ->exists();

            if ($exists) {
                return response()->json([
                    'code' => 400,
                    'message' => '该钱包地址已被其他承兑商使用',
                ], 400);
            }

            $merchant->update([
                'wallet_address' => $validated['wallet_address'],
            ]);

            // 同步余额
            $this->balanceService->syncBalance($merchant);

            return response()->json([
                'code' => 200,
                'message' => '绑定成功',
                'data' => [
                    'wallet_address' => $merchant->wallet_address,
                    'contract_balance' => $merchant->contract_balance,
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('绑定钱包失败', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'code' => 500,
                'message' => '绑定失败：' . $e->getMessage(),
            ], 500);
        }
    }
}
