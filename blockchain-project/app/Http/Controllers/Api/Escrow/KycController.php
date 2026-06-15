<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\ApiController;
use App\Models\UserAuth;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * KYC实名认证控制器
 */
class KycController extends ApiController
{
    /**
     * 获取KYC状态
     * GET /api/escrow/user/kyc/status
     */
    public function getStatus()
    {
        $user = auth('api')->user();
        
        $auth = UserAuth::query()->where('user_id', $user->user_id)->first();
        
        if (!$auth) {
            return $this->successWithData([
                'status' => 'not_submitted',
                'realName' => null,
                'idCard' => null,
            ]);
        }
        
        // status: 0=未认证, 1=待审核, 2=已通过, 3=已驳回
        $statusMap = [
            0 => 'not_submitted',
            1 => 'pending',
            2 => 'approved',
            3 => 'rejected',
        ];
        
        $data = [
            'status' => $statusMap[$auth->status] ?? 'not_submitted',
            'realName' => $auth->real_name,
            'idCard' => $auth->id_card ? substr($auth->id_card, 0, 6) . '********' . substr($auth->id_card, -4) : null,
            'approvedAt' => $auth->status == 2 ? $auth->updated_at : null,
            'rejectReason' => $auth->status == 3 ? ($auth->reason ?? '信息不符') : null,
        ];

        if ($auth->status == 2 || $auth->status == 3) {
            $data['idCardFront'] = $auth->id_card_front;
            $data['idCardBack'] = $auth->id_card_back;
            $data['idCardHand'] = $auth->id_card_hand;
        }

        if ($auth->status == 3) {
            $data['realNameFull'] = $auth->real_name;
            $data['idCardFull'] = $auth->id_card;
        }

        return $this->successWithData($data);
    }

    /**
     * 获取KYC实名信息（承兑商申请时使用）
     * GET /api/escrow/user/kyc/info
     */
    public function getKycInfo()
    {
        $user = auth('api')->user();

        $auth = UserAuth::query()->where('user_id', $user->user_id)->first();

        if (!$auth || $auth->status != 2) {
            return $this->error(4001, '请先完成实名认证（KYC）后再申请承兑商');
        }

        return $this->successWithData([
            'realName' => $auth->real_name,
            'idCard' => $auth->id_card,
            'idCardMasked' => substr($auth->id_card, 0, 6) . '********' . substr($auth->id_card, -4),
            'idCardFront' => $auth->id_card_front,
            'idCardBack' => $auth->id_card_back,
            'idCardHand' => $auth->id_card_hand,
        ]);
    }
    
    /**
     * 提交KYC认证
     * POST /api/escrow/user/kyc/submit
     */
    public function submit(Request $request, UserService $userService)
    {
        if ($vr = $this->verifyField($request->all(), [
            'realName' => 'required|string|min:2|max:50',
            'idCard' => 'required|string|size:18',
            'idCardFrontUrl' => 'required|url',
            'idCardBackUrl' => 'required|url',
            'idCardHandUrl' => 'required|url',
        ])) return $vr;
        
        $user = auth('api')->user();
        
        try {
            $existing = UserAuth::query()->where('user_id', $user->user_id)->first();
            if ($existing) {
                if ($existing->status == 1) {
                    return $this->error(4001, '您的认证申请正在审核中，请勿重复提交');
                }
                if ($existing->status == 2) {
                    return $this->error(4001, '您已完成实名认证');
                }
            }
            
            // 检查身份证号是否已被其他用户使用（排除已驳回的）
            $idCardExists = UserAuth::query()
                ->where('id_card', $request->idCard)
                ->where('user_id', '!=', $user->user_id)
                ->where('status', '!=', 3)
                ->exists();
            
            if ($idCardExists) {
                return $this->error(4001, '该身份证号已被使用');
            }
            
            if ($existing && $existing->status == 3) {
                $existing->update([
                    'real_name' => $request->realName,
                    'id_card' => $request->idCard,
                    'id_card_front' => $request->idCardFrontUrl,
                    'id_card_back' => $request->idCardBackUrl,
                    'id_card_hand' => $request->idCardHandUrl,
                    'status' => 1,
                    'reason' => null,
                ]);
            } else {
                $primaryParams = [
                    'real_name' => $request->realName,
                    'id_card' => $request->idCard,
                ];
                $userService->primaryAuth($user, $primaryParams);
                
                $topParams = [
                    'id_card_front' => $request->idCardFrontUrl,
                    'id_card_back' => $request->idCardBackUrl,
                    'id_card_hand' => $request->idCardHandUrl,
                ];
                $userService->topAuth($user, $topParams);
            }
            
            Log::info('KYC认证提交成功', [
                'user_id' => $user->user_id,
                'real_name' => $request->realName,
            ]);
            
            return $this->success('提交成功，请等待审核');
            
        } catch (\Exception $e) {
            Log::error('KYC认证提交失败', [
                'user_id' => $user->user_id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return $this->error(4001, $e->getMessage());
        }
    }
}

