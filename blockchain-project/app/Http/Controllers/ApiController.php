<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Traits\ApiResponse;
use App\Traits\FileTools;
use App\Traits\RedisTool;
use App\Traits\Tools;
use Illuminate\Support\Facades\Validator;

class ApiController extends Controller
{
    use FileTools, Tools, RedisTool, ApiResponse;

    /**
     * 获取当前用户
     */
    public function current_user()
    {
        $user = auth('api')->user();
        if (blank($user)) {
            return null;
        } else {
            if ($user->status == User::user_status_freeze) {
                throw new ApiException('账号被冻结，请联系客服');
            }
            return $user;
        }
    }

    /**
     * 验证字段
     */
    protected function verifyField($data, $rules, $messages = [])
    {
        $validator = Validator::make($data, $rules, $messages);
        
        if ($validator->fails()) {
            return response()->json([
                'code' => 422,
                'message' => $validator->errors()->first(),
            ], 422);
        }
        
        return null;
    }
}
