<?php

namespace App\Services\Escrow;

use App\Models\Escrow\OrderProof;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ProofService
{
    /**
     * 上传凭证
     */
    public function uploadProof(
        int $orderId,
        int $uploaderId,
        int $uploaderType,
        int $proofType,
        UploadedFile $file
    ): OrderProof {
        // 上传到 OSS
        $path = $file->store('escrow/proofs/' . date('Y/m/d'), 'oss');
        $fileUrl = Storage::disk('oss')->url($path);
        
        $fileType = str_starts_with($file->getMimeType(), 'video/') ? 'video' : 'image';

        return OrderProof::create([
            'order_id' => $orderId,
            'uploader_id' => $uploaderId,
            'uploader_type' => $uploaderType,
            'proof_type' => $proofType,
            'file_url' => $fileUrl,
            'file_type' => $fileType,
            'status' => 0,
        ]);
    }

    /**
     * 获取订单凭证列表
     */
    public function getProofs(int $orderId): array
    {
        return OrderProof::where('order_id', $orderId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();
    }

    /**
     * 审核凭证
     */
    public function reviewProof(int $proofId, bool $approved, int $reviewerId, ?string $remark = null): bool
    {
        $proof = OrderProof::findOrFail($proofId);
        
        $proof->status = $approved ? 1 : 2;
        $proof->reviewer_id = $reviewerId;
        $proof->review_remark = $remark;
        $proof->reviewed_at = now();
        
        return $proof->save();
    }
}
