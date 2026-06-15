'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { Header } from '@/components/layout';
import { Button } from '@/components/ui/button';
import { Download, FileText, Loader2 } from 'lucide-react';
import api from '@/lib/api';

export default function GuidePage() {
  const router = useRouter();
  const [guideData, setGuideData] = useState<any>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api.get('/escrow/guide')
      .then((res) => {
        setGuideData(res.data);
      })
      .catch(() => {})
      .finally(() => setLoading(false));
  }, []);

  const fileUrl = guideData?.url;
  const fileName = guideData?.name || '新手指南';
  const ext = (guideData?.extension || '').toLowerCase();
  const isPdf = ext === 'pdf';
  const isImage = ['png', 'jpg', 'jpeg', 'gif', 'webp'].includes(ext);
  const isPpt = ['ppt', 'pptx'].includes(ext);
  const isDoc = ['doc', 'docx'].includes(ext);

  const getViewerUrl = (url: string) => {
    return `https://view.officeapps.live.com/op/embed.aspx?src=${encodeURIComponent(url)}`;
  };

  return (
    <div className="min-h-screen bg-background">
      <Header title="新手指南" />

      <div className="p-4">
        {loading ? (
          <div className="flex items-center justify-center py-20">
            <Loader2 className="w-6 h-6 animate-spin text-muted-foreground" />
          </div>
        ) : !fileUrl ? (
          <div className="text-center py-20">
            <FileText className="w-12 h-12 mx-auto text-muted-foreground mb-4" />
            <p className="text-muted-foreground">暂未上传新手指南</p>
            <Button variant="outline" className="mt-4" onClick={() => router.back()}>
              返回
            </Button>
          </div>
        ) : (
          <div className="space-y-4">
            {isPdf ? (
              <iframe
                src={fileUrl}
                className="w-full rounded-lg border"
                style={{ height: 'calc(100vh - 140px)' }}
              />
            ) : isImage ? (
              <div className="flex justify-center">
                <img src={fileUrl} alt={fileName} className="max-w-full rounded-lg" />
              </div>
            ) : (isPpt || isDoc) ? (
              <iframe
                src={getViewerUrl(fileUrl)}
                className="w-full rounded-lg border"
                style={{ height: 'calc(100vh - 140px)' }}
                allowFullScreen
              />
            ) : (
              <div className="text-center py-20">
                <FileText className="w-12 h-12 mx-auto text-muted-foreground mb-4" />
                <p className="text-muted-foreground mb-4">{fileName}</p>
                <Button onClick={() => window.open(fileUrl, '_blank')}>
                  <Download className="w-4 h-4 mr-2" />
                  下载文件
                </Button>
              </div>
            )}

            {(isPpt || isDoc) && (
              <div className="text-center">
                <Button variant="outline" size="sm" onClick={() => window.open(fileUrl, '_blank')}>
                  <Download className="w-4 h-4 mr-2" />
                  下载原文件
                </Button>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
