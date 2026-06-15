<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WithdrawalService;
use App\Models\UsdtWithdrawal;
use App\Models\WithdrawalConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;

class WithdrawalController extends Controller
{
    protected $withdrawalService;

    public function __construct(WithdrawalService $withdrawalService)
    {
        $this->withdrawalService = $withdrawalService;
    }

    /**
     * 获取提币配置
     */
    public function getConfig()
    {
        $config = WithdrawalConfig::where('type', WithdrawalConfig::TYPE_USDT)->first();
        
        if (!$config) {
            return $this->error('配置不存在');
        }

        $user = auth()->user();
        $wallet = $user->wallet;

        // 计算今日已提币金额
        $todayWithdrawn = UsdtWithdrawal::where('user_id', $user->id)
            ->whereDate('created_at', today())
            ->whereIn('status', [UsdtWithdrawal::STATUS_PENDING, UsdtWithdrawal::STATUS_PROCESSING, UsdtWithdrawal::STATUS_COMPLETED])
            ->sum('amount');

        return $this->success([
            'min_amount' => $config->min_amount,
            'daily_limit' => $config->daily_limit,
            'daily_remaining' => max(0, $config->daily_limit - $todayWithdrawn),
            'gas_fee_min' => $config->gas_fee_min,
            'gas_fee_max' => $config->gas_fee_max,
            'estimated_gas_fee' => $config->getEstimatedGasFee(),
            'available_balance' => $wallet->usdt ?? 0,
            'frozen_balance' => $wallet->usdt_frozen ?? 0,
            'enabled' => $config->enabled,
            'notice' => $config->notice,
        ]);
    }

    /**
     * 创建提币申请
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'address' => ['required', 'regex:/^0x[a-fA-F0-9]{40}$/'],
            'amount' => 'required|numeric|min:0.1',
            'trade_password' => 'required|string|size:6',
            'sms_code' => 'required|string|size:6',
        ], [
            'address.required' => '请输入提币地址',
            'address.regex' => '请输入正确的 BSC-USDT 地址',
            'amount.required' => '请输入提币数量',
            'amount.min' => '提币数量不能小于 0.1 USDT',
            'trade_password.required' => '请输入交易密码',
            'trade_password.size' => '交易密码必须为 6 位数字',
            'sms_code.required' => '请输入短信验证码',
            'sms_code.size' => '验证码必须为 6 位数字',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first());
        }

        $user = auth()->user();

        // 验证实名认证
        if (!$user->is_verified) {
            return $this->error('请先完成实名认证');
        }

        // 验证交易密码
        if (!$user->payword || !Hash::check($request->trade_password, $user->payword)) {
            // 记录错误次数
            $this->recordPasswordError($user->id);
            return $this->error('交易密码错误');
        }

        // 验证短信验证码
        if (!$this->verifySmsCode($user->phone, $request->sms_code)) {
            return $this->error('短信验证码错误或已过期');
        }

        try {
            $withdrawal = $this->withdrawalService->createUsdtWithdrawal(
                $user->id,
                $request->address,
                $request->amount
            );

            return $this->success([
                'withdrawal_id' => $withdrawal->id,
                'amount' => $withdrawal->amount,
                'gas_fee' => $withdrawal->gas_fee,
                'total_amount' => $withdrawal->total_amount,
                'status' => $withdrawal->status,
                'created_at' => $withdrawal->created_at->toDateTimeString(),
            ], '提币申请已提交，请等待审核');
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * 提币记录列表
     */
    public function list(Request $request)
    {
        $user = auth()->user();
        
        $query = UsdtWithdrawal::where('user_id', $user->id);

        // 状态筛选
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // 时间筛选
        if ($request->has('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->has('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        $withdrawals = $query->orderBy('created_at', 'desc')
            ->paginate($request->per_page ?? 20);

        return $this->success([
            'list' => $withdrawals->items(),
            'total' => $withdrawals->total(),
            'current_page' => $withdrawals->currentPage(),
            'per_page' => $withdrawals->perPage(),
        ]);
    }

    /**
     * 提币详情
     */
    public function detail($id)
    {
        $user = auth()->user();
        
        $withdrawal = UsdtWithdrawal::where('user_id', $user->id)
            ->where('id', $id)
            ->first();

        if (!$withdrawal) {
            return $this->error('提币记录不存在');
        }

        return $this->success([
            'id' => $withdrawal->id,
            'address' => $withdrawal->address,
            'masked_address' => $withdrawal->masked_address,
            'amount' => $withdrawal->amount,
            'gas_fee' => $withdrawal->gas_fee,
            'total_amount' => $withdrawal->total_amount,
            'status' => $withdrawal->status,
            'status_text' => $withdrawal->status_text,
            'tx_hash' => $withdrawal->tx_hash,
            'explorer_url' => $withdrawal->explorer_url,
            'reject_reason' => $withdrawal->reject_reason,
            'fail_reason' => $withdrawal->fail_reason,
            'created_at' => $withdrawal->created_at->toDateTimeString(),
            'completed_at' => $withdrawal->completed_at ? $withdrawal->completed_at->toDateTimeString() : null,
        ]);
    }

    /**
     * 发送短信验证码
     */
    public function sendSmsCode(Request $request)
    {
        $user = auth()->user();
        
        // 检查发送频率
        $cacheKey = 'sms_code_sent:' . $user->phone;
        if (cache()->has($cacheKey)) {
            $remaining = cache()->get($cacheKey);
            return $this->error("请 {$remaining} 秒后再试");
        }

        // 生成验证码
        $code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
        
        // 存储验证码（5分钟有效）
        cache()->put('sms_code:' . $user->phone, $code, 300);
        
        // 设置发送冷却（60秒）
        cache()->put($cacheKey, 60, 60);

        // TODO: 调用短信服务发送验证码
        // $this->smsService->send($user->phone, $code);

        return $this->success(null, '验证码已发送');
    }

    /**
     * 验证短信验证码
     */
    protected function verifySmsCode($phone, $code)
    {
        if (config('app.sms_test_mode') && (string)$code === '000000') {
            return true;
        }

        $cachedCode = cache()->get('sms_code:' . $phone);
        
        if (!$cachedCode) {
            return false;
        }

        if ($cachedCode !== $code) {
            return false;
        }

        cache()->forget('sms_code:' . $phone);
        
        return true;
    }

    /**
     * 记录密码错误次数
     */
    protected function recordPasswordError($userId)
    {
        $cacheKey = 'trade_password_error:' . $userId;
        $errors = cache()->get($cacheKey, 0) + 1;
        
        if ($errors >= 3) {
            // 锁定 10 分钟
            cache()->put('trade_password_locked:' . $userId, true, 600);
            cache()->forget($cacheKey);
        } else {
            cache()->put($cacheKey, $errors, 600);
        }
    }

    /**
     * 成功响应
     */
    protected function success($data = null, $message = 'success')
    {
        return response()->json([
            'code' => 0,
            'message' => $message,
            'data' => $data,
        ]);
    }

    /**
     * 错误响应
     */
    protected function error($message, $code = 1)
    {
        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => null,
        ]);
    }
}
