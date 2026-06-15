<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\ApiController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class UploadController extends ApiController
{
    /**
     * 上传图片
     */
    public function uploadImage(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'image' => 'required|image|max:5120',
        ])) return $vr;

        try {
            $file = $request->file('image');
            $extension = strtolower($file->getClientOriginalExtension());
            $filename = 'chat/' . date('Ymd') . '/' . uniqid() . '.' . $extension;

            $disk = Storage::disk('minio');
            $disk->put($filename, file_get_contents($file->getRealPath()), 'public');
            $url = $disk->url($filename);

            return $this->successWithData([
                'url' => $url,
                'path' => $filename,
            ], '上传成功');
        } catch (\Exception $e) {
            \Log::error('管理端图片上传失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->error('上传失败: ' . $e->getMessage());
        }
    }

    /**
     * 上传文件（PPT/PDF/DOC等）
     */
    public function uploadFile(Request $request)
    {
        if ($vr = $this->verifyField($request->all(), [
            'file' => 'required|file|max:51200',
        ])) return $vr;

        try {
            $file = $request->file('file');
            $extension = strtolower($file->getClientOriginalExtension());
            $allowed = ['ppt', 'pptx', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'gif'];

            if (!in_array($extension, $allowed)) {
                return $this->error('不支持的文件格式，允许: ' . implode(', ', $allowed));
            }

            $filename = 'guide/' . date('Ymd') . '/' . uniqid() . '.' . $extension;

            $disk = Storage::disk('minio');
            $disk->put($filename, file_get_contents($file->getRealPath()), 'public');
            $url = $disk->url($filename);

            return $this->successWithData([
                'url' => $url,
                'path' => $filename,
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'extension' => $extension,
            ], '上传成功');
        } catch (\Exception $e) {
            \Log::error('管理端文件上传失败', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return $this->error('上传失败: ' . $e->getMessage());
        }
    }
}
