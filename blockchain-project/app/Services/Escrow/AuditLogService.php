<?php

namespace App\Services\Escrow;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AuditLogService
{
    /**
     * 记录操作日志
     */
    public function log(
        int $userId,
        string $action,
        string $resource,
        ?int $resourceId = null,
        ?array $data = null,
        ?string $ip = null
    ): void {
        try {
            DB::table('escrow_audit_logs')->insert([
                'user_id' => $userId,
                'action' => $action,
                'resource' => $resource,
                'resource_id' => $resourceId,
                'data' => $data ? json_encode($data) : null,
                'ip_address' => $ip ?? request()->ip(),
                'user_agent' => request()->userAgent(),
                'created_at' => now(),
            ]);
        } catch (\Exception $e) {
            // 日志记录失败不应影响业务
            Log::error('Failed to write audit log', [
                'error' => $e->getMessage(),
                'user_id' => $userId,
                'action' => $action,
            ]);
        }
    }

    /**
     * 记录订单操作
     */
    public function logOrderAction(int $userId, string $action, int $orderId, ?array $data = null): void
    {
        $this->log($userId, $action, 'escrow_order', $orderId, $data);
    }

    /**
     * 记录资产操作
     */
    public function logAssetAction(int $userId, string $action, ?array $data = null): void
    {
        $this->log($userId, $action, 'member_asset', null, $data);
    }

    /**
     * 记录承兑商操作
     */
    public function logMerchantAction(int $userId, string $action, int $merchantId, ?array $data = null): void
    {
        $this->log($userId, $action, 'otc_merchant', $merchantId, $data);
    }

    /**
     * 查询操作日志
     */
    public function query(array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $query = DB::table('escrow_audit_logs');

        if (!empty($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (!empty($filters['resource'])) {
            $query->where('resource', $filters['resource']);
        }

        if (!empty($filters['start_date'])) {
            $query->where('created_at', '>=', $filters['start_date']);
        }

        if (!empty($filters['end_date'])) {
            $query->where('created_at', '<=', $filters['end_date']);
        }

        $total = $query->count();
        $data = $query->orderByDesc('created_at')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();

        return [
            'data' => $data,
            'total' => $total,
            'current_page' => $page,
            'per_page' => $perPage,
        ];
    }
}
