<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WithdrawalService;
use App\Models\CnyWithdrawal;
use App\Models\WithdrawalConfig;
use App\Models\UserPaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;

class MerchantWithdrawalController extends Controller
{
    protected $withdrawalService;

    public function __construct(WithdrawalService $withdrawalService)
    {
        $this->withdrawalService = $withdrawalService;
    }

    /**
     * 获取提现配置
     */
    public function getConfig()
    {
        $config = WithdrawalConfig::where('type', WithdrawalConfig::TYPE_CNY)->first();
        
        if (!$config) {
            return $this->error('配置不存在');
        }

        $merchant = auth()->user()->merchant;

        // 计算今日已提现金额
        $todayWithdrawn = CnyWithdrawal::where('merchant_id', $merchant->id)
            ->whereDate('created_at', today())
            ->whereIn('status', [CnyWithdrawal::STATUS_PENDING, CnyWithdrawal::STATUS_PROCESSING, CnyWithdrawal::STATUS_COMPLETED])
            ->sum('amount');

        return $this->success([
            'min_amount' => $config->min_amount,
            'daily_limit' => $config->daily_limit,
            'daily_remaining' => max(0, $config->daily_limit - $todayWithdrawn),
            'fee_rules' => $config->fee_rules,
            'available_balance' => $merchant->balance ?? 0,
            'frozen_balance' => $merchant->cny_frozen ?? 0,
            'enabled' => $config->enabled,
            'notice' => $config->notice,
        ]);
    }

    /**
     * 获取收款方式列表
     */
    public function getPaymentMethods()
    {
        $merchant = auth()->user()->merchant;
        
        $methods = UserPaymentMethod::where('user_id', $merchant->user_id)
            ->where('status', 1)
            ->get()
            ->map(function ($method) {
                return [
                    'id' => $method->id,
                    'type' => $method->type,
                    'type_text' => $method->type_text,
                    'account_name' => $method->account_name,
                    'account_number_masked' => $this->maskAccountNumber($method->account_number, $method->type),
                    'bank_name' => $method->bank_name ?? null,
                ];
            });

        return $this->success($methods);
    }

    /**
     * 计算手续费
     */
    public function calculateFee(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first());
        }

        $config = WithdrawalConfig::where('type', WithdrawalConfig::TYPE_CNY)->first();
        $fee = $config->calculateFee($request->amount);
        $actualAmount = $request->amount - $fee;

        return $this->success([
            'amount' => $request->amount,
            'fee' => $fee,
            'actual_amount' => $actualAmount,
        ]);
    }

    /**
     * 创建提现申请
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'payment_method_id' => 'required|exists:user_payment_methods,id',
            'amount' => 'required|numeric|min:1',
            'trade_password' => 'required|string|size:6',
            'sms_code' => 'required|string|size:6',
        ], [
            'payment_method_id.required' => '请选择收款方式',
            'payment_method_id.exists' => '收款方式不存在',
            'amount.required' => '请输入提现金额',
            'amount.min' => '提现金额不能小于 1 CNY',
            'trade_password.required' => '请输入交易密码',
            'sms_code.required' => '请输入短信验证码',
        ]);

        if ($validator->fails()) {
            return $this->error($validator->errors()->first());
        }

        $user = auth()->user();
        $merchant = $user->merchant;

        // 验证实名认证
        if (!$merchant->is_verified) {
            return $this->error('请先完成实名认证');
        }

        // 验证交易密码
        if (!$user->payword || !Hash::check($request->trade_password, $user->payword)) {
            return $this->error('交易密码错误');
        }

        // 验证短信验证码
        if (!$this->verifySmsCode($user->phone, $request->sms_code)) {
            return $this->error('短信验证码错误或已过期');
        }

        // 获取收款方式
        $paymentMethod = UserPaymentMethod::where('id', $request->payment_method_id)
            ->where('user_id', $user->id)
            ->first();

        if (!$paymentMethod) {
            return $this->error('收款方式不存在');
        }

        $paymentAccount = [
            'type' => $paymentMethod->type,
            'account_name' => $paymentMethod->account_name,
            'account_number' => $paymentMethod->account_number,
            'bank_name' => $paymentMethod->bank_name ?? null,
            'bank_branch' => $paymentMethod->bank_branch ?? null,
        ];

        try {
            $withdrawal = $this->withdrawalService->createCnyWithdrawal(
                $merchant->id,
                $request->amount,
                $paymentMethod->type,
                $paymentAccount
            );

            return $this->success([
                'withdrawal_id' => $withdrawal->id,
                'amount' => $withdrawal->amount,
                'fee' => $withdrawal->fee,
                'actual_amount' => $withdrawal->actual_amount,
                'status' => $withdrawal->status,
                'created_at' => $withdrawal->created_at->toDateTimeString(),
            ], '提现申请已提交，请等待审核');
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * 提现记录列表
     */
    public function list(Request $request)
    {
        $merchant = auth()->user()->merchant;
        
        $query = CnyWithdrawal::where('merchant_id', $merchant->id);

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
     * 提现详情
     */
    public function detail($id)
    {
        $merchant = auth()->user()->merchant;
        
        $withdrawal = CnyWithdrawal::where('merchant_id', $merchant->id)
            ->where('id', $id)
            ->first();

        if (!$withdrawal) {
            return $this->error('提现记录不存在');
        }

        return $this->success([
            'id' => $withdrawal->id,
            'amount' => $withdrawal->amount,
            'fee' => $withdrawal->fee,
            'actual_amount' => $withdrawal->actual_amount,
            'payment_method' => $withdrawal->payment_method,
            'payment_method_text' => $withdrawal->payment_method_text,
            'account_name' => $withdrawal->account_name,
            'account_number_masked' => $withdrawal->account_number_masked,
            'status' => $withdrawal->status,
            'status_text' => $withdrawal->status_text,
            'reject_reason' => $withdrawal->reject_reason,
            'fail_reason' => $withdrawal->fail_reason,
            'payment_voucher' => $withdrawal->payment_voucher,
            'created_at' => $withdrawal->created_at->toDateTimeString(),
            'completed_at' => $withdrawal->completed_at ? $withdrawal->completed_at->toDateTimeString() : null,
        ]);
    }

    /**
     * 脱敏账号
     */
    protected function maskAccountNumber($accountNumber, $type)
    {
        $length = strlen($accountNumber);
        
        if ($type === 'bank') {
            if ($length <= 8) {
                return str_repeat('*', $length);
            }
            return substr($accountNumber, 0, 4) . str_repeat('*', $length - 8) . substr($accountNumber, -4);
        } else {
            if ($length <= 7) {
                return str_repeat('*', $length);
            }
            return substr($accountNumber, 0, 3) . str_repeat('*', $length - 7) . substr($accountNumber, -4);
        }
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
        
        if (!$cachedCode || $cachedCode !== $code) {
            return false;
        }

        cache()->forget('sms_code:' . $phone);
        return true;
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
