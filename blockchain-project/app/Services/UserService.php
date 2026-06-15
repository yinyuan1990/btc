<?php


namespace App\Services;


use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\UserAuth;
use Illuminate\Support\Facades\DB;

class UserService
{
    public function verifySecurityCode($user, $codes)
    {
        if ($user['phone_status'] == 1) {
            if (blank($user['phone'])) return '手机未绑定';
            if (!isset($codes['sms_code']) || blank($codes['sms_code'])) return '手机验证码不能为空';
            $checkResult1 = checkSMSCode($user['phone'], $codes['sms_code'], '', $user['country_code']);
            if ($checkResult1 !== true) return $checkResult1;
        }
        if ($user['email_status'] == 1) {
            if (blank($user['email'])) return '邮箱未绑定';
            if (!isset($codes['email_code']) || blank($codes['email_code'])) return '邮箱验证码不能为空';
            $checkResult2 = checkEmailCode($user['email'], $codes['email_code']);
            if ($checkResult2 !== true) return $checkResult2;
        }
        if ($user['google_status'] == 1) {
            if (blank($user['google_token'])) return '谷歌验证未绑定';
            if (!isset($codes['google_code']) || blank($codes['google_code'])) return '谷歌验证码不能为空';
            $checkResult3 = checkGoogleToken($user['google_token'], $codes['google_code']);
            if ($checkResult3 !== true) return $checkResult3;
        }
        return true;
    }

    public function verifyCode($user, $code_type, $code)
    {
        if ($code_type == 1) {
            if (blank($user['phone'])) return '手机未绑定';
            $checkResult = checkSMSCode($user['phone'], $code, '', $user['country_code']);
        } elseif ($code_type == 2) {
            if (blank($user['email'])) return '邮箱未绑定';
            $checkResult = checkEmailCode($user['email'], $code);
        } else {
            if (blank($user['google_token'])) return '谷歌验证未绑定';
            $checkResult = checkGoogleToken($user['google_token'], $code);
        }
        return $checkResult;
    }

    public function getAuthInfo($user)
    {
        $auth = UserAuth::query()->where('user_id', $user['user_id'])->first();
        if (blank($auth)) {
            $auth = [
                'primary_status' => 0,
                'status' => 0,
                'primary_status_text' => UserAuth::$primaryStatusMap[0],
                'status_text' => UserAuth::$statusMap[0],
            ];
        }
        return $auth;
    }

    public function primaryAuth($user, $params)
    {
        //验证证件真实性
        //        if (! (new Identify())->verify($data['identify_name'],$data['identify_card'],$data['identify_sex'])) return -1;

        // 已锁定实名姓名：禁止变更
        if ((int)($user->kyc_name_locked ?? 0) === 1) {
            $existing = UserAuth::query()->where('user_id', $user['user_id'])->first();
            if ($existing) {
                // 已有认证信息则不允许修改实名姓名/证件号
                if (!blank($params['real_name']) && $existing->real_name !== $params['real_name']) {
                    throw new ApiException('实名姓名已锁定，不可修改');
                }
                if (!blank($params['id_card']) && $existing->id_card !== $params['id_card']) {
                    throw new ApiException('证件信息已锁定，不可修改');
                }
            }
        }

        // 同一用户重复提交：如果已存在认证记录则不再创建
        $byUser = UserAuth::query()->where('user_id', $user['user_id'])->first();
        if (!blank($byUser)) {
            // 如果已认证（初级）则直接返回
            return $byUser;
        }

        $find = UserAuth::query()->where('id_card', $params['id_card'])->first();
        if (!blank($find)) throw new ApiException('该证件已被认证');

        DB::beginTransaction();
        try {

            $params['user_id'] = $user['user_id'];
            $params['auth_level'] = 1;
            $auth = UserAuth::query()->create($params);
            $user->update(['user_auth_level' => User::user_auth_level_primary]);
            // 初级认证成功后锁定实名姓名
            $user->update(['kyc_name_locked' => 1]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return $auth;
    }

    public function topAuth($user, $params)
    {
        $auth = UserAuth::query()->where('user_id', $user['user_id'])->first();
        if (blank($auth)) throw new ApiException('请先完成初级认证');
        if ($auth->status == UserAuth::STATUS_AUTH) throw new ApiException('已认证用户不可修改');

        $updateData = [
            'status' => 1,
        ];

        if (!empty($params['id_card_front'])) {
            $updateData['id_card_front'] = $params['id_card_front'];
        }
        if (!empty($params['id_card_back'])) {
            $updateData['id_card_back'] = $params['id_card_back'];
        }
        if (!empty($params['id_card_hand'])) {
            $updateData['id_card_hand'] = $params['id_card_hand'];
        }

        return $auth->update($updateData);
    }
}
