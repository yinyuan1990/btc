'use client';

import { useState, useRef } from 'react';
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Upload, X, Image as ImageIcon, Video } from 'lucide-react';
import { uploadProof } from '@/lib/api/order';

interface ProofUploadProps {
  orderId: number;
  onUploadSuccess?: () => void;
}

interface UploadedFile {
  url: string;
  type: 'image' | 'video';
}

export function ProofUpload({ orderId, onUploadSuccess }: ProofUploadProps) {
  const [files, setFiles] = useState<UploadedFile[]>([]);
  const [uploading, setUploading] = useState(false);
  const inputRef = useRef<HTMLInputElement>(null);

  const handleFileSelect = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    // 验证文件类型
    const isImage = file.type.startsWith('image/');
    const isVideo = file.type.startsWith('video/');
    if (!isImage && !isVideo) {
      alert('请选择图片或视频文件');
      return;
    }

    // 验证文件大小 (图片 10MB, 视频 50MB)
    const maxSize = isImage ? 10 * 1024 * 1024 : 50 * 1024 * 1024;
    if (file.size > maxSize) {
      alert(`文件大小不能超过 ${isImage ? '10MB' : '50MB'}`);
      return;
    }

    setUploading(true);
    try {
      // 模拟上传到 OSS，实际项目中需要调用上传接口
      const fakeUrl = URL.createObjectURL(file);
      const fileType = isImage ? 'image' : 'video';

      // 调用后端保存凭证
      await uploadProof(orderId, { fileUrl: fakeUrl, fileType });

      setFiles((prev) => [...prev, { url: fakeUrl, type: fileType }]);
      onUploadSuccess?.();
    } catch {
      alert('上传失败，请重试');
    } finally {
      setUploading(false);
      if (inputRef.current) {
        inputRef.current.value = '';
      }
    }
  };

  const handleRemove = (index: number) => {
    setFiles((prev) => prev.filter((_, i) => i !== index));
  };

  return (
    <Card>
      <CardHeader className="pb-2">
        <CardTitle className="text-base">付款凭证</CardTitle>
      </CardHeader>
      <CardContent>
        {/* 已上传文件列表 */}
        {files.length > 0 && (
          <div className="flex flex-wrap gap-2 mb-4">
            {files.map((file, index) => (
              <div key={index} className="relative w-20 h-20 rounded-lg overflow-hidden bg-secondary">
                {file.type === 'image' ? (
                  <img src={file.url} alt="凭证" className="w-full h-full object-cover" />
                ) : (
                  <div className="w-full h-full flex items-center justify-center">
                    <Video className="w-8 h-8 text-muted-foreground" />
                  </div>
                )}
                <button
                  onClick={() => handleRemove(index)}
                  className="absolute top-1 right-1 w-5 h-5 bg-black/50 rounded-full flex items-center justify-center"
                >
                  <X className="w-3 h-3 text-white" />
                </button>
              </div>
            ))}
          </div>
        )}

        {/* 上传按钮 */}
        <input
          ref={inputRef}
          type="file"
          accept="image/*,video/*"
          onChange={handleFileSelect}
          className="hidden"
        />
        <Button
          variant="secondary"
          className="w-full"
          onClick={() => inputRef.current?.click()}
          disabled={uploading}
        >
          {uploading ? (
            '上传中...'
          ) : (
            <>
              <Upload className="w-4 h-4 mr-2" />
              上传凭证
            </>
          )}
        </Button>

        <p className="text-xs text-muted-foreground mt-2 text-center">
          支持图片和视频，图片最大 10MB，视频最大 50MB
        </p>
      </CardContent>
    </Card>
  );
}
