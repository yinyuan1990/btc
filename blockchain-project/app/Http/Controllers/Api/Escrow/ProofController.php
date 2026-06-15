<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use App\Models\Escrow\EscrowOrder;
use App\Models\Escrow\OrderProof;
use App\Services\Escrow\BankVerifyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class ProofController extends Controller
{
    protected BankVerifyService $bankVerifyService;

    public function __construct(BankVerifyService $bankVerifyService)
    {
        $this->bankVerifyService = $bankVerifyService;
    }

    /**
     * 上传凭证
     * POST /api/escrow/proof/upload
     */
    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'order_id' => 'required|integer',
            'proof_type' => 'required|in:1,2',
            'file' => 'required|file|mimes:jpg,jpeg,png,mp4|max:10240', // 视频最大10MB，图片在后续检查中限制为2MB
        ]);

        $userId = auth()->id();

        // 验证订单归属
        $order = EscrowOrder::where('id', $request->order_id)
            ->where('member_id', $userId)
            ->firstOrFail();

        $file = $request->file('file');
        $fileType = in_array(strtolower($file->getClientOriginalExtension()), ['mp4']) ? 'video' : 'image';

        if ($fileType === 'image' && $file->getSize() > 2 * 1024 * 1024) {
            return response()->json([
                'code' => 400,
                'message' => '图片大小不能超过2MB',
            ], 400);
        }

        $path = 'proofs/' . date('Ymd') . '/' . uniqid() . '.' . $file->getClientOriginalExtension();
        $disk = Storage::disk('minio');
        $disk->put($path, file_get_contents($file->getRealPath()), 'public');
        $url = $disk->url($path);

        $proof = OrderProof::create([
            'order_id' => $request->order_id,
            'uploader_id' => $userId,
            'uploader_type' => OrderProof::UPLOADER_MEMBER,
            'proof_type' => $request->proof_type,
            'file_url' => $url,
            'file_type' => $fileType,
            'status' => OrderProof::STATUS_PENDING,
        ]);

        // 自动验证凭证（如果启用）
        $autoVerifyEnabled = config('escrow.bank.auto_verify', false);
        if ($autoVerifyEnabled && $fileType === 'image') {
            try {
                $verifyResult = $this->bankVerifyService->verifyProof($proof);

                Log::info('凭证自动验证结果', [
                    'proof_id' => $proof->id,
                    'order_id' => $order->id,
                    'result' => $verifyResult,
                ]);

                return response()->json([
                    'code' => 0,
                    'message' => '凭证上传成功',
                    'data' => [
                        'proof' => $proof,
                        'auto_verify' => $verifyResult,
                    ],
                ]);
            } catch (\Exception $e) {
                Log::error('凭证自动验证失败', [
                    'proof_id' => $proof->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json([
            'code' => 0,
            'message' => '凭证上传成功',
            'data' => $proof,
        ]);
    }

    /**
     * 获取订单凭证列表
     * GET /api/escrow/proof/{orderId}
     */
    public function list(int $orderId): JsonResponse
    {
        $userId = auth()->id();

        // 验证订单归属
        EscrowOrder::where('id', $orderId)
            ->where('member_id', $userId)
            ->firstOrFail();

        $proofs = OrderProof::where('order_id', $orderId)
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'code' => 0,
            'data' => $proofs,
        ]);
    }
}
