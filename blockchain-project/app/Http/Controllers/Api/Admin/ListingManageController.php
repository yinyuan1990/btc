<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Escrow\MerchantListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ListingManageController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:admin');
    }

    /**
     * 挂单列表
     * GET /api/admin/listing/list
     */
    public function list(Request $request): JsonResponse
    {
        $query = MerchantListing::with(['merchant.user:user_id,username,phone'])
            ->orderByDesc('updated_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }

        if ($request->filled('merchant_keyword')) {
            $keyword = $request->merchant_keyword;
            $query->whereHas('merchant.user', function ($q) use ($keyword) {
                $q->where('username', 'like', "%{$keyword}%")
                  ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }

        $filterOnline = $request->filled('is_online') ? (int) $request->is_online : null;
        $perPage = min((int) ($request->per_page ?? 20), 100);

        if ($filterOnline !== null) {
            // 在线状态在 Cache 里，无法用 SQL 筛选，需要取全量后过滤再分页
            $all = $query->get();
            $mapped = $all->map(function ($item) {
                $merchant = $item->merchant;
                $user = $merchant ? $merchant->user : null;
                $userId = $user ? $user->user_id : null;
                return [
                    'item' => $item,
                    'merchant' => $merchant,
                    'user' => $user,
                    'is_online' => $userId ? Cache::has('user-is-online-' . $userId) : false,
                ];
            })->filter(function ($row) use ($filterOnline) {
                return $filterOnline === 1 ? $row['is_online'] : !$row['is_online'];
            });

            $total = $mapped->count();
            $page = max(1, (int) ($request->page ?? 1));
            $paged = $mapped->slice(($page - 1) * $perPage, $perPage)->values();

            $items = $paged->map(function ($row) {
                return $this->formatListing($row['item'], $row['user'], $row['is_online']);
            });
        } else {
            $data = $query->paginate($perPage);
            $total = $data->total();
            $page = $data->currentPage();

            $items = collect($data->items())->map(function ($item) {
                $merchant = $item->merchant;
                $user = $merchant ? $merchant->user : null;
                $userId = $user ? $user->user_id : null;
                $isOnline = $userId ? Cache::has('user-is-online-' . $userId) : false;
                return $this->formatListing($item, $user, $isOnline);
            });
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $items,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    private function formatListing($item, $user, $isOnline)
    {
        return [
            'id' => $item->id,
            'merchant_id' => $item->merchant_id,
            'merchant_name' => $user ? $user->username : '-',
            'merchant_phone' => $user ? $user->phone : '-',
            'type' => $item->type,
            'type_text' => $item->type == MerchantListing::TYPE_BUY ? '买入USDT' : '卖出USDT',
            'payment_method' => $item->payment_method ?? 'bank',
            'price' => $item->price,
            'min_amount' => $item->min_amount,
            'max_amount' => $item->max_amount,
            'available_amount' => $item->available_amount,
            'traded_amount' => $item->traded_amount,
            'status' => $item->status,
            'status_text' => $item->status == MerchantListing::STATUS_ACTIVE ? '上架' : '下架',
            'is_online' => $isOnline,
            'created_at' => $item->created_at ? $item->created_at->format('Y-m-d H:i:s') : null,
            'updated_at' => $item->updated_at ? $item->updated_at->format('Y-m-d H:i:s') : null,
        ];
    }

    /**
     * 挂单统计
     * GET /api/admin/listing/stats
     */
    public function stats(): JsonResponse
    {
        $total = MerchantListing::count();
        $active = MerchantListing::where('status', MerchantListing::STATUS_ACTIVE)->count();
        $inactive = MerchantListing::where('status', MerchantListing::STATUS_INACTIVE)->count();
        $buyActive = MerchantListing::where('status', MerchantListing::STATUS_ACTIVE)
            ->where('type', MerchantListing::TYPE_BUY)->count();
        $sellActive = MerchantListing::where('status', MerchantListing::STATUS_ACTIVE)
            ->where('type', MerchantListing::TYPE_SELL)->count();

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'total' => $total,
                'active' => $active,
                'inactive' => $inactive,
                'buy_active' => $buyActive,
                'sell_active' => $sellActive,
            ],
        ]);
    }

    /**
     * 强制下架挂单
     * POST /api/admin/listing/{id}/force-offline
     */
    public function forceOffline(Request $request, $id): JsonResponse
    {
        $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        $listing = MerchantListing::find($id);

        if (!$listing) {
            return response()->json([
                'code' => 1,
                'message' => '挂单不存在',
            ]);
        }

        if ($listing->status == MerchantListing::STATUS_INACTIVE) {
            return response()->json([
                'code' => 1,
                'message' => '该挂单已经是下架状态',
            ]);
        }

        DB::beginTransaction();
        try {
            $listing->status = MerchantListing::STATUS_INACTIVE;
            $listing->save();

            $admin = $request->user('admin');
            \Log::info('管理员强制下架挂单', [
                'admin_id' => $admin ? $admin->id : null,
                'listing_id' => $id,
                'merchant_id' => $listing->merchant_id,
                'reason' => $request->reason ?? '无',
            ]);

            DB::commit();

            return response()->json([
                'code' => 0,
                'message' => '已强制下架',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'code' => 1,
                'message' => '操作失败: ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * 强制上架挂单
     * POST /api/admin/listing/{id}/force-online
     */
    public function forceOnline(Request $request, $id): JsonResponse
    {
        $listing = MerchantListing::find($id);

        if (!$listing) {
            return response()->json([
                'code' => 1,
                'message' => '挂单不存在',
            ]);
        }

        if ($listing->status == MerchantListing::STATUS_ACTIVE) {
            return response()->json([
                'code' => 1,
                'message' => '该挂单已经是上架状态',
            ]);
        }

        DB::beginTransaction();
        try {
            $listing->status = MerchantListing::STATUS_ACTIVE;
            $listing->save();

            $admin = $request->user('admin');
            \Log::info('管理员强制上架挂单', [
                'admin_id' => $admin ? $admin->id : null,
                'listing_id' => $id,
                'merchant_id' => $listing->merchant_id,
            ]);

            DB::commit();

            return response()->json([
                'code' => 0,
                'message' => '已上架',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'code' => 1,
                'message' => '操作失败: ' . $e->getMessage(),
            ]);
        }
    }
}
