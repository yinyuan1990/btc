<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Escrow\OtcMerchant;
use App\Models\AdminLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class MerchantController extends Controller
{
    /**
     * 获取承兑商列表
     */
    public function index(Request $request)
    {
        $query = OtcMerchant::with('user');

        // 搜索
        if ($request->filled('keyword')) {
            $keyword = $request->keyword;
            $query->whereHas('user', function($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }

        // 筛选状态
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // 筛选实名认证状态
        if ($request->filled('kyc_status') && $request->kyc_status !== 'all') {
            $query->whereHas('user', function($q) use ($request) {
                $q->where('user_auth_level', $request->kyc_status);
            });
        }

        // 排序
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // 分页
        $perPage = $request->get('page_size', 20);
        $merchants = $query->paginate($perPage);

        // 格式化数据
        $list = $merchants->items();
        foreach ($list as &$merchant) {
            // 获取累计交易金额
            $totalAmount = DB::table('escrow_orders')
                ->where('merchant_id', $merchant->id)
                ->where('status', 3)
                ->sum('usdt_amount');

            $merchant->real_name = $merchant->user->real_name ?? '';
            $merchant->phone = $merchant->user->phone ?? '';
            $merchant->kyc_status = $merchant->user->user_auth_level ?? 0;
            $merchant->total_trade_amount = $totalAmount;
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $list,
                'total' => $merchants->total(),
                'current_page' => $merchants->currentPage(),
                'per_page' => $merchants->perPage(),
                'last_page' => $merchants->lastPage(),
            ]
        ]);
    }

    /**
     * 开启承兑商
     */
    public function enable(Request $request, $id)
    {
        $merchant = OtcMerchant::find($id);

        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '承兑商不存在',
                'data' => null
            ], 404);
        }

        if ($merchant->status == 1) {
            return response()->json([
                'code' => 400,
                'message' => '承兑商已开启',
                'data' => null
            ], 400);
        }

        $oldData = $merchant->toArray();
        $merchant->status = 1;
        $merchant->save();

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'merchant_enable',
            "开启承兑商 #{$id}",
            $request,
            $oldData,
            $merchant->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '开启成功',
            'data' => null
        ]);
    }

    /**
     * 禁用承兑商
     */
    public function disable(Request $request, $id)
    {
        $merchant = OtcMerchant::find($id);

        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '承兑商不存在',
                'data' => null
            ], 404);
        }

        if ($merchant->status == 0) {
            return response()->json([
                'code' => 400,
                'message' => '承兑商已禁用',
                'data' => null
            ], 400);
        }

        $oldData = $merchant->toArray();
        $merchant->status = 0;
        $merchant->save();

        // 下架所有挂单
        DB::table('merchant_orders')
            ->where('merchant_id', $id)
            ->where('status', 'active')
            ->update([
                'status' => 'offline',
                'updated_at' => now(),
            ]);

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'merchant_disable',
            "禁用承兑商 #{$id}，已自动下架所有挂单",
            $request,
            $oldData,
            $merchant->toArray()
        );

        return response()->json([
            'code' => 0,
            'message' => '禁用成功，已自动下架所有挂单',
            'data' => null
        ]);
    }

    /**
     * 重置密码
     */
    public function resetPassword(Request $request, $id)
    {
        $merchant = OtcMerchant::with('user')->find($id);

        if (!$merchant) {
            return response()->json([
                'code' => 404,
                'message' => '承兑商不存在',
                'data' => null
            ], 404);
        }

        if (!$merchant->user) {
            return response()->json([
                'code' => 404,
                'message' => '关联用户不存在',
                'data' => null
            ], 404);
        }

        // 生成随机密码（8位，包含字母和数字）
        $newPassword = Str::random(4) . rand(1000, 9999);

        // 更新用户密码
        $user = $merchant->user;
        $user->password = Hash::make($newPassword);
        $user->save();

        // 发送短信通知（这里需要集成短信服务）
        // TODO: 发送短信
        // $this->sendSMS($user->phone, "您的新密码是：{$newPassword}，请及时登录修改。");

        // 记录操作日志
        $this->logAdminAction(
            auth('admin')->id(),
            'merchant_reset_password',
            "重置承兑商 #{$id} 密码",
            $request,
            null,
            ['new_password' => $newPassword]
        );

        return response()->json([
            'code' => 0,
            'message' => '密码重置成功',
            'data' => [
                'new_password' => $newPassword,
                'phone' => $user->phone,
            ]
        ]);
    }

    /**
     * 记录管理员操作日志
     */
    private function logAdminAction($adminId, $type, $content, $request, $oldData = null, $newData = null)
    {
        AdminLog::create([
            'admin_id' => $adminId,
            'type' => $type,
            'content' => $content,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'before_data' => $oldData ? json_encode($oldData) : null,
            'after_data' => $newData ? json_encode($newData) : null,
            'result' => 'success',
            'created_at' => now(),
        ]);
    }
}
