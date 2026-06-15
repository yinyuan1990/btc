<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use Illuminate\Http\Request;

class AdminLogController extends Controller
{
    public function list(Request $request)
    {
        $pageSize = (int) $request->input('page_size', 20);
        $pageSize = $pageSize > 0 ? min($pageSize, 100) : 20;

        $query = AdminLog::query()->orderByDesc('id');

        if ($request->filled('admin_id')) {
            $query->where('admin_id', (int) $request->input('admin_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('keyword')) {
            $keyword = trim((string) $request->input('keyword'));
            $query->where(function ($q) use ($keyword) {
                $q->where('content', 'like', "%{$keyword}%")
                    ->orWhere('admin_name', 'like', "%{$keyword}%")
                    ->orWhere('ip', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        $paginator = $query->paginate($pageSize);

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => [
                'list' => $paginator->items(),
                'total' => $paginator->total(),
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
            ],
        ]);
    }

    public function detail(int $id)
    {
        $log = AdminLog::query()->find($id);

        if (!$log) {
            return response()->json([
                'code' => 0,
                'message' => 'success',
                'data' => null,
            ]);
        }

        return response()->json([
            'code' => 0,
            'message' => 'success',
            'data' => $log,
        ]);
    }

    public function export(Request $request)
    {
        $query = AdminLog::query()->orderByDesc('id');

        if ($request->filled('admin_id')) {
            $query->where('admin_id', (int) $request->input('admin_id'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        $rows = $query->limit(5000)->get([
            'id', 'admin_name', 'type', 'content', 'ip', 'result', 'created_at',
        ]);

        $filename = 'operation_logs_' . date('Ymd_His') . '.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename={$filename}",
        ];

        $callback = function () use ($rows) {
            $fp = fopen('php://output', 'w');
            fwrite($fp, "\xEF\xBB\xBF");
            fputcsv($fp, ['ID', 'Admin', 'Type', 'Content', 'IP', 'Result', 'Created At']);
            foreach ($rows as $row) {
                fputcsv($fp, [
                    $row->id,
                    $row->admin_name,
                    $row->type,
                    $row->content,
                    $row->ip,
                    $row->result,
                    $row->created_at,
                ]);
            }
            fclose($fp);
        };

        return response()->stream($callback, 200, $headers);
    }
}

