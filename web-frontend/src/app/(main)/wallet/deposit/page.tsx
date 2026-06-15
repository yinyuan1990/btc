'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { useQuery } from '@tanstack/react-query';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { Badge } from '@/components/ui/badge';
import api from '@/lib/api';
import { QRCodeSVG } from 'qrcode.react';
import { Copy, AlertCircle, CheckCircle, Clock, XCircle, Construction } from 'lucide-react';

const STATUS_MAP = {
  0: { label: '待确认', icon: Clock, color: 'bg-yellow-100 text-yellow-800' },
  1: { label: '已到账', icon: CheckCircle, color: 'bg-green-100 text-green-800' },
  2: { label: '失败', icon: XCircle, color: 'bg-red-100 text-red-800' },
};

export default function DepositPage() {
  const router = useRouter();
  const { toast } = useToast();
  const [showQR, setShowQR] = useState(false);

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl min-h-[60vh] flex flex-col items-center justify-center">
      <div className="flex flex-col items-center gap-4 text-center">
        <Construction className="h-16 w-16 text-muted-foreground" />
        <h1 className="text-2xl font-semibold">充值功能暂未开放</h1>
        <p className="text-muted-foreground text-sm max-w-xs">该功能正在建设中，敬请期待。</p>
        <Button
          variant="outline"
          className="mt-4"
          onClick={() => router.back()}
        >
          返回
        </Button>
      </div>
    </div>
  );

  // 获取充币地址
  const { data: addressData, isLoading: addressLoading } = useQuery({
    queryKey: ['deposit-address'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { address: string; network: string; token: string } }>('/escrow/crypto/deposit-address');
      return res.data;
    },
  });

  // 获取充币记录
  const { data: recordsData, isLoading: recordsLoading } = useQuery({
    queryKey: ['deposit-records'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { list: any[]; total: number } }>('/escrow/crypto/deposit-records');
      return res.data;
    },
  });

  const handleCopy = async (text: string) => {
    const { copyToClipboard } = await import('@/lib/utils');
    await copyToClipboard(text);
    toast({
      title: '复制成功',
      description: '已复制到剪贴板',
    });
  };

  if (addressLoading) {
    return (
      <div className="container mx-auto px-4 py-6 max-w-4xl">
        <Skeleton className="h-8 w-32 mb-6" />
        <Card className="p-6">
          <Skeleton className="h-20 w-full mb-4" />
          <Skeleton className="h-32 w-full" />
        </Card>
      </div>
    );
  }

  const address = addressData?.address || '';

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl">
      <h1 className="text-2xl font-bold mb-6">充币</h1>

      {/* 安全提示 */}
      <Alert className="mb-6">
        <AlertCircle className="h-4 w-4" />
        <AlertDescription>
          <div className="space-y-1">
            <p className="font-semibold">充币提示：</p>
            <ul className="list-disc list-inside text-sm space-y-1">
              <li>请务必选择 <strong>TRON 网络</strong> 进行转账</li>
              <li>仅支持 <strong>USDT</strong> 充值</li>
              <li>最小充值金额：<strong>10 USDT</strong></li>
              <li>到账时间：通常 <strong>3-5 分钟</strong>，需等待区块确认</li>
              <li>请勿向此地址充值任何其他资产，否则资产将无法找回</li>
            </ul>
          </div>
        </AlertDescription>
      </Alert>

      {/* 充币地址 */}
      <Card className="p-4 md:p-6 mb-6">
        <h2 className="text-lg font-semibold mb-4">充币地址</h2>
        
        <div className="space-y-4">
          {/* 网络和币种 */}
          <div className="flex items-center gap-3">
            <Badge className="bg-blue-500/15 text-blue-400 border border-blue-500/30">TRON (TRC-20)</Badge>
            <Badge className="bg-green-500/15 text-green-400 border border-green-500/30">USDT</Badge>
          </div>

          {/* 二维码 */}
          <div className="flex flex-col items-center py-3">
            <div className="bg-white p-3 rounded-xl">
              <QRCodeSVG value={address} size={140} />
            </div>
          </div>

          {/* 地址 */}
          <div>
            <div className="text-sm text-muted-foreground mb-2">充币地址</div>
            <div className="flex items-center gap-2 bg-secondary/50 border border-border rounded-lg px-3 py-2.5">
              <code className="text-xs md:text-sm font-mono break-all select-all flex-1 text-foreground leading-relaxed">
                {address}
              </code>
              <Button
                variant="ghost"
                size="icon"
                className="shrink-0"
                onClick={() => handleCopy(address)}
              >
                <Copy className="h-4 w-4" />
              </Button>
            </div>
          </div>
        </div>
      </Card>

      {/* 充币记录 */}
      <Card className="p-6">
        <h2 className="text-lg font-semibold mb-4">充币记录</h2>

        {recordsLoading ? (
          <div className="space-y-3">
            {[1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-20 w-full" />
            ))}
          </div>
        ) : recordsData?.list && recordsData.list.length > 0 ? (
          <div className="space-y-3">
            {recordsData.list.map((record: any) => {
              const statusInfo = STATUS_MAP[record.status as keyof typeof STATUS_MAP];
              const StatusIcon = statusInfo.icon;

              return (
                <div
                  key={record.id}
                  className="border rounded-lg p-4 hover:bg-gray-50 transition-colors"
                >
                  <div className="flex items-start justify-between mb-2">
                    <div className="flex-1">
                      <div className="flex items-center gap-2 mb-1">
                        <span className="font-medium">+{record.amount} USDT</span>
                        <Badge className={statusInfo.color}>
                          <StatusIcon className="h-3 w-3 mr-1" />
                          {statusInfo.label}
                        </Badge>
                      </div>
                      <div className="text-xs text-gray-500 space-y-1">
                        <div>TXID: {record.txid.substring(0, 20)}...</div>
                        <div>确认数: {record.confirmations}/12</div>
                        <div>{new Date(record.createdAt).toLocaleString('zh-CN')}</div>
                      </div>
                    </div>
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => window.open(`https://tronscan.org/#/transaction/${record.txid}`, '_blank')}
                    >
                      查看
                    </Button>
                  </div>
                </div>
              );
            })}
          </div>
        ) : (
          <div className="text-center text-gray-400 py-8">
            暂无充币记录
          </div>
        )}
      </Card>
    </div>
  );
}
