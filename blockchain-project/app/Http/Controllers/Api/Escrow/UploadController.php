<?php

namespace App\Http\Controllers\Api\Escrow;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class UploadController extends Controller
{
    /**
     * 上传图片
     * POST /api/escrow/upload/image
     */
    public function uploadImage(Request $request)
    {
        $file = $request->file('image') ?? $request->file('file');

        if (!$file) {
            return response()->json([
                'code' => 1,
                'message' => '请选择图片文件',
            ], 400);
        }

        if ($file->getSize() > 5 * 1024 * 1024) {
            return response()->json([
                'code' => 1,
                'message' => '图片大小不能超过5MB',
            ], 400);
        }

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $extension = strtolower($file->getClientOriginalExtension());
        if (!in_array($extension, $allowedExtensions)) {
            return response()->json([
                'code' => 1,
                'message' => '只支持 jpg, jpeg, png, gif, webp 格式的图片',
            ], 400);
        }

        try {
            $directory = 'uploads';
            if ($request->has('type')) {
                $type = $request->input('type');
                if (in_array($type, ['kyc', 'payment', 'chat'])) {
                    $directory = $type;
                }
            }

            $filename = $directory . '/' . date('Ymd') . '/' . uniqid() . '.' . $extension;
            $disk = Storage::disk('minio');
            $disk->put($filename, file_get_contents($file->getRealPath()), 'public');
            $url = $disk->url($filename);

            Log::info('图片上传成功 [MinIO]', [
                'path' => $filename,
                'url' => $url,
            ]);

            return response()->json([
                'code' => 0,
                'message' => '上传成功',
                'data' => [
                    'url' => $url,
                    'path' => $filename,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('图片上传失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'code' => 1,
                'message' => '上传失败: ' . $e->getMessage(),
            ], 500);
        }
    }
}
