<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\OtcMerchant;
use App\Models\User;
use App\Services\ConfigService;
use App\Services\TronService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * 承兑商申请控制器
 */
class MerchantApplyController extends Controller
{
    protected TronService $tronService;
    protected ConfigService $configService;

    public function __construct(TronService $tronService, ConfigService $configService)
    {
        $this->tronService = $tronService;
        $this->configService = $configService;
    }
    /**
     * 提交承兑商申请
     * POST /api/merchant/apply
     */
    public function apply(Request $request): JsonResponse
    {
        // 预处理：去除身份证号和钱包地址的空格
        $data = $request->all();
        if (isset($data['id_card'])) {
            $data['id_card'] = trim(str_replace(' ', '', $data['id_card']));
        }
        if (isset($data['wallet_address'])) {
            $data['wallet_address'] = trim(str_replace(' ', '', $data['wallet_address']));
        }

        $depositConfig = $this->configService->getDepositConfig();
        $minDeposit = $depositConfig['min_deposit'] ?? 1000;

        $validator = Validator::make($data, [
            'wallet_address' => 'required|string|size:34',
            'deposit_amount' => "required|numeric|min:{$minDeposit}",
            'deposit_tx_hash' => 'required|string|max:64',
        ], [
            'wallet_address.required' => '请输入TRON钱包地址',
            'wallet_address.size' => 'TRON钱包地址必须是34位',
            'deposit_amount.required' => '请输入保证金金额',
            'deposit_amount.min' => "保证金最低{$minDeposit} USDT",
            'deposit_tx_hash.required' => '请输入转账哈希',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'code' => 422,
                'message' => $validator->errors()->first(),
                'data' => null,
            ], 422);
        }

        try {
            $user = auth('api')->user();

            // 检查是否已通过实名认证，并自动获取KYC信息
            $userAuth = \App\Models\UserAuth::where('user_id', $user->user_id)
                ->where('status', 2)
                ->first();

            if (!$userAuth) {
                return response()->json([
                    'code' => 400,
                    'message' => '请先完成实名认证（KYC）后再申请承兑商',
                    'data' => ['need_kyc' => true],
                ], 400);
            }

            $data['real_name'] = $userAuth->real_name;
            $data['id_card'] = $userAuth->id_card;
            $data['id_card_front'] = $userAuth->id_card_front;
            $data['id_card_back'] = $userAuth->id_card_back;
            $data['id_card_hand'] = $userAuth->id_card_hand ?: '';

            // ==================== 链上验证 ====================
            // 1. 检查交易哈希是否已被其他用户使用（排除自己的旧记录）
            $existingTx = OtcMerchant::where('deposit_tx_hash', $data['deposit_tx_hash'])
                ->where('user_id', '!=', $user->user_id)
                ->first();
            if ($existingTx) {
                return response()->json([
                    'code' => 400,
                    'message' => '该交易哈希已被使用，请勿重复提交',
                    'data' => null,
                ], 400);
            }

            // 2. 验证TRON交易哈希
            $platformAddress = config('blockchain.tron.platform_address') ?: env('TRON_PLATFORM_ADDRESS');
            $verifyResult = $this->tronService->verifyUSDTTransaction(
                $data['deposit_tx_hash'],
                $platformAddress,
                (float)$data['deposit_amount']
            );

            if (!$verifyResult['valid']) {
                Log::warning('承兑商申请：交易验证失败', [
                    'user_id' => $user->user_id,
                    'tx_hash' => $data['deposit_tx_hash'],
                    'reason' => $verifyResult['message'],
                ]);

                return response()->json([
                    'code' => 400,
                    'message' => '保证金交易验证失败：' . $verifyResult['message'],
                    'data' => null,
                ], 400);
            }

            Log::info('承兑商申请：交易验证成功', [
                'user_id' => $user->user_id,
                'tx_hash' => $data['deposit_tx_hash'],
                'parsed_data' => $verifyResult['data']['parsed'] ?? null,
            ]);
            // ==================== 链上验证结束 ====================

            // 检查钱包地址是否已被其他承兑商使用
            $walletUsed = OtcMerchant::where('wallet_address', $data['wallet_address'])
                ->where('user_id', '!=', $user->user_id)
                ->first();
            if ($walletUsed) {
                return response()->json([
                    'code' => 400,
                    'message' => '该钱包地址已被其他承兑商使用，请更换钱包地址',
                    'data' => null,
                ], 400);
            }

            // 检查是否已经申请过
            $existingMerchant = OtcMerchant::where('user_id', $user->user_id)->first();
            if ($existingMerchant) {
                // 如果是被拒绝/被冻结状态，允许重新申请（更新现有记录）
                if (
                    $existingMerchant->status === OtcMerchant::STATUS_REJECTED
                    || $existingMerchant->status === OtcMerchant::STATUS_FROZEN
                ) {
                    DB::beginTransaction();

                    $existingMerchant->update([
                        'wallet_address' => $data['wallet_address'],
                        'deposit_amount' => $data['deposit_amount'],
                        'deposit_time' => now(),
                        'deposit_tx_hash' => $data['deposit_tx_hash'],
                        'status' => OtcMerchant::STATUS_PENDING,
                        'real_name' => $data['real_name'],
                        'id_card' => $data['id_card'],
                        'id_card_front' => $data['id_card_front'],
                        'id_card_back' => $data['id_card_back'],
                        'id_card_hand' => $data['id_card_hand'],
                        'business_license' => $data['business_license'] ?? null,
                        'admin_note' => null, // 清空之前的拒绝原因
                    ]);

                    DB::commit();

                    return response()->json([
                        'code' => 0,
                        'message' => '申请重新提交成功，请等待审核',
                        'data' => [
                            'merchant_id' => $existingMerchant->id,
                            'status' => $existingMerchant->status,
                            'created_at' => $existingMerchant->created_at->toDateTimeString(),
                        ],
                    ]);
                }

                // 其他状态不允许重复申请
                $statusText = [
                    OtcMerchant::STATUS_PENDING => '待审核',
                    OtcMerchant::STATUS_ACTIVE => '已通过',
                    OtcMerchant::STATUS_REJECTED => '已拒绝',
                    OtcMerchant::STATUS_FROZEN => '已冻结',
                    OtcMerchant::STATUS_CANCELLED => '已注销',
                ];

                return response()->json([
                    'code' => 400,
                    'message' => '您已申请过承兑商，当前状态：' . ($statusText[$existingMerchant->status] ?? '未知'),
                    'data' => null,
                ], 400);
            }

            DB::beginTransaction();

            // 创建承兑商记录
            $merchant = OtcMerchant::create([
                'user_id' => $user->user_id,
                'wallet_address' => $data['wallet_address'],
                'deposit_amount' => $data['deposit_amount'],
                'deposit_time' => now(),
                'deposit_tx_hash' => $data['deposit_tx_hash'],
                'status' => OtcMerchant::STATUS_PENDING, // 0=待审核
                'kyc_status' => OtcMerchant::KYC_PENDING, // 0=待认证
                'real_name' => $data['real_name'],
                'id_card' => $data['id_card'],
                'id_card_front' => $data['id_card_front'],
                'id_card_back' => $data['id_card_back'],
                'id_card_hand' => $data['id_card_hand'],
                'business_license' => $data['business_license'] ?? null, // 可选
                'total_trade_amount' => 0,
                'total_trade_count' => 0,
                'global_switch_status' => 0, // 默认关闭，审核通过后开启
            ]);

            DB::commit();

            return response()->json([
                'code' => 0,
                'message' => '申请提交成功，请等待审核',
                'data' => [
                    'merchant_id' => $merchant->id,
                    'status' => $merchant->status,
                    'created_at' => $merchant->created_at->toDateTimeString(),
                ],
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            Log::error('承兑商申请异常', [
                'error' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'code' => 500,
                'message' => '申请提交失败：' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    /**
     * 查询申请状态
     * GET /api/merchant/apply/status
     */
    public function getStatus(): JsonResponse
    {
        try {
            $user = auth('api')->user();

            // 检查KYC状态
            $userAuth = \App\Models\UserAuth::where('user_id', $user->user_id)->first();
            $kycApproved = $userAuth && $userAuth->status == 2;

            $merchant = OtcMerchant::where('user_id', $user->user_id)->first();

            if (!$merchant) {
                return response()->json([
                    'code' => 0,
                    'message' => 'success',
                    'data' => [
                        'has_applied' => false,
                        'status' => null,
                        'kyc_approved' => $kycApproved,
                    ],
                ]);
            }

            $statusText = [
                OtcMerchant::STATUS_PENDING => '待审核',
                OtcMerchant::STATUS_ACTIVE => '已通过',
                OtcMerchant::STATUS_REJECTED => '已拒绝',
                OtcMerchant::STATUS_FROZEN => '已冻结',
                OtcMerchant::STATUS_CANCELLED => '已注销',
            ];

            $gaCommission = \App\Models\Escrow\GaCommissionSummary::where('merchant_id', $merchant->id)->first();

            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => [
                    'has_applied' => true,
                    'merchant_id' => $merchant->id,
                    'status' => $merchant->status,
                    'status_text' => $statusText[$merchant->status] ?? '未知',
                    'kyc_status' => $merchant->kyc_status,
                    'kyc_approved' => $kycApproved,
                    'deposit_amount' => $merchant->deposit_amount,
                    'wallet_address' => $merchant->wallet_address,
                    'deposit_tx_hash' => $merchant->deposit_tx_hash,
                    'business_license' => $merchant->business_license,
                    'is_general_agent' => (bool) $merchant->is_general_agent,
                    'ga_commission' => $gaCommission ? [
                        'total_earned' => $gaCommission->total_earned,
                        'total_paid' => $gaCommission->total_paid,
                        'unpaid' => $gaCommission->unpaid,
                    ] : null,
                    'created_at' => $merchant->created_at->toDateTimeString(),
                    'admin_note' => $merchant->admin_note,
                ],
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'code' => 500,
                'message' => '查询失败：' . $e->getMessage(),
                'data' => null,
            ], 500);
        }
    }

    /**
     * 获取申请要求
     * GET /api/merchant/apply/requirements
     */
    public function getRequirements(): JsonResponse
    {
        $depositConfig = $this->configService->getDepositConfig();
        $minDeposit = $depositConfig['min_deposit'] ?? 1000;

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'min_deposit' => $minDeposit,
                'platform_address' => config('blockchain.tron.platform_address') ?: env('TRON_PLATFORM_ADDRESS', ''),
                'required_documents' => [
                    'id_card_front' => '身份证正面',
                    'id_card_back' => '身份证反面',
                    'id_card_hand' => '手持身份证照片',
                ],
                'optional_documents' => [
                    'business_license' => '营业执照（企业承兑商）',
                ],
                'rules' => [
                    "1. 保证金最低{$minDeposit} USDT",
                    '2. 必须完成实名认证',
                    '3. 必须提供真实有效的身份证件',
                    '4. 保证金将锁定在智能合约中',
                    '5. 违规操作将扣除保证金',
                    '6. 申请审核时间：1-3个工作日',
                ],
            ],
        ]);
    }
}
