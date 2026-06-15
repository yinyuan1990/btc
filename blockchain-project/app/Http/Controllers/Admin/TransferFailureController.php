<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TransferFailure;
use App\Services\Blockchain\BlockchainServiceFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TransferFailureController extends Controller
{
    public function list(Request $request): JsonResponse
    {
        $query = TransferFailure::with('order:id,order_no,order_type,status,usdt_amount,source')
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $list = $query->paginate($request->input('per_page', 20));

        return response()->json([
            'code' => 0,
            'data' => [
                'list' => $list->items(),
                'total' => $list->total(),
                'pending_count' => TransferFailure::where('status', 'pending')->count(),
            ],
        ]);
    }

    public function retry(int $id, Request $request): JsonResponse
    {
        $record = TransferFailure::findOrFail($id);

        if ($record->status === 'resolved') {
            return response()->json(['code' => 400, 'message' => '该记录已处理完成']);
        }

        if (empty($record->to_address) || $record->amount <= 0) {
            return response()->json(['code' => 400, 'message' => '转账信息不完整，无法重试']);
        }

        $record->update(['status' => 'retrying', 'retry_count' => $record->retry_count + 1]);

        try {
            $blockchain = BlockchainServiceFactory::create();
            $txHash = $blockchain->transferUsdt($record->to_address, $record->amount);

            $admin = auth('admin')->user();
            $record->update([
                'status' => 'resolved',
                'resolved_tx_hash' => $txHash,
                'resolved_by' => $admin ? $admin->id : null,
                'resolved_at' => now(),
                'admin_note' => ($record->admin_note ? $record->admin_note . "\n" : '') .
                    '[' . now()->toDateTimeString() . '] 重试转账成功: ' . $txHash,
            ]);

            Log::info('TransferFailure retry success', ['id' => $id, 'txHash' => $txHash]);

            return response()->json([
                'code' => 0,
                'message' => '重试转账成功',
                'data' => ['tx_hash' => $txHash],
            ]);
        } catch (\Exception $e) {
            $record->update([
                'status' => 'pending',
                'admin_note' => ($record->admin_note ? $record->admin_note . "\n" : '') .
                    '[' . now()->toDateTimeString() . '] 重试失败: ' . $e->getMessage(),
            ]);

            Log::error('TransferFailure retry failed', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json([
                'code' => 500,
                'message' => '重试失败: ' . $e->getMessage(),
            ]);
        }
    }

    public function resolve(int $id, Request $request): JsonResponse
    {
        $request->validate([
            'action' => 'required|in:manual_resolved,ignore',
            'note' => 'required|string|max:500',
            'tx_hash' => 'nullable|string|max:100',
        ]);

        $record = TransferFailure::findOrFail($id);
        $admin = auth('admin')->user();

        $status = $request->action === 'ignore' ? 'ignored' : 'resolved';

        $record->update([
            'status' => $status,
            'resolved_tx_hash' => $request->tx_hash ?: $record->resolved_tx_hash,
            'resolved_by' => $admin ? $admin->id : null,
            'resolved_at' => now(),
            'admin_note' => ($record->admin_note ? $record->admin_note . "\n" : '') .
                '[' . now()->toDateTimeString() . '] ' . $request->note,
        ]);

        return response()->json([
            'code' => 0,
            'message' => $status === 'ignored' ? '已忽略' : '已标记为已处理',
        ]);
    }
}
