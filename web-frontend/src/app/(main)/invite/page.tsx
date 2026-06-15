'use client';

import { useState } from 'react';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatTime } from '@/lib/utils';
import { useToast } from '@/components/ui/use-toast';
import { Copy, Users, UserPlus, Share2, CheckCircle, ChevronLeft, ChevronRight, QrCode } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';

export default function InvitePage() {
  const { toast } = useToast();
  const [page, setPage] = useState(1);

  const { data: inviteInfo } = useQuery({
    queryKey: ['invite-info'],
    queryFn: async () => {
      const res = await api.get('/escrow/invite/info');
      return (res as any).data;
    },
  });

  const { data: referrals, isLoading } = useQuery({
    queryKey: ['invite-referrals', page],
    queryFn: async () => {
      const res = await api.get('/escrow/invite/referrals', { params: { page, per_page: 20 } });
      return (res as any).data;
    },
  });

  const inviteCode = inviteInfo?.invite_code || '';
  const inviteLink = typeof window !== 'undefined'
    ? `${window.location.origin}/register?ref=${inviteCode}`
    : '';

  const handleCopy = async (text: string, label: string) => {
    try {
      const { copyToClipboard } = await import('@/lib/utils');
      const ok = await copyToClipboard(text);
      if (ok) {
        toast({ title: '复制成功', description: `${label}已复制到剪贴板` });
      }
    } catch {
      toast({ title: '复制失败', variant: 'destructive' });
    }
  };

  return (
    <div>
      <Header title="邀请好友" />

      <div className="p-4 space-y-4">
        {/* 邀请码卡片 */}
        <Card className="bg-gradient-to-br from-primary/15 to-blue-500/10 border-primary/20">
          <CardContent className="p-6">
            <div className="text-center mb-6">
              <div className="w-16 h-16 rounded-full bg-primary/20 flex items-center justify-center mx-auto mb-3">
                <UserPlus className="w-8 h-8 text-primary" />
              </div>
              <h2 className="text-xl font-bold mb-1">邀请好友，获得奖励</h2>
              <p className="text-sm text-muted-foreground">快分享邀请码或链接给好友，可以获得好友交易额0.3%的佣金返还</p>
            </div>

            {/* 邀请码 */}
            <div className="bg-background rounded-lg p-4 mb-3">
              <div className="text-xs text-muted-foreground mb-1">我的邀请码</div>
              <div className="flex items-center justify-between">
                <span className="text-2xl font-bold tracking-widest text-primary">{inviteCode || '--'}</span>
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => handleCopy(inviteCode, '邀请码')}
                  disabled={!inviteCode}
                >
                  <Copy className="w-4 h-4 mr-1" />
                  复制
                </Button>
              </div>
            </div>

            {/* 邀请链接 */}
            <div className="bg-background rounded-lg p-4 mb-3">
              <div className="text-xs text-muted-foreground mb-1">邀请链接</div>
              <div className="text-xs text-muted-foreground break-all mb-2 font-mono">{inviteLink || '--'}</div>
              <Button
                className="w-full"
                size="sm"
                onClick={() => handleCopy(inviteLink, '邀请链接')}
                disabled={!inviteCode}
              >
                <Share2 className="w-4 h-4 mr-2" />
                复制邀请链接
              </Button>
            </div>

            {/* 二维码 */}
            {inviteLink && inviteCode && (
              <div className="bg-background rounded-lg p-4 mb-4 flex flex-col items-center">
                <div className="text-xs text-muted-foreground mb-3 flex items-center gap-1">
                  <QrCode className="w-3.5 h-3.5" />
                  扫码注册
                </div>
                <div className="bg-white p-3 rounded-lg shadow-sm">
                  <QRCodeSVG value={inviteLink} size={180} level="M" />
                </div>
                <div className="text-xs text-muted-foreground mt-2">截图分享二维码给好友</div>
              </div>
            )}

            {/* 统计 */}
            <div className="grid grid-cols-2 gap-3">
              <div className="bg-background rounded-lg p-3 text-center">
                <div className="text-2xl font-bold text-primary">{inviteInfo?.direct_count ?? 0}</div>
                <div className="text-xs text-muted-foreground">已邀请人数</div>
              </div>
              <div className="bg-background rounded-lg p-3 text-center">
                <div className="text-2xl font-bold text-green-600">
                  {inviteInfo?.is_merchant ? '承兑商' : '会员'}
                </div>
                <div className="text-xs text-muted-foreground">我的身份</div>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* 说明 */}
        <Card>
          <CardContent className="p-4">
            <div className="flex items-start gap-3">
              <CheckCircle className="w-5 h-5 text-green-600 flex-shrink-0 mt-0.5" />
              <div className="text-sm text-muted-foreground space-y-1">
                <p>好友通过你的邀请码或链接注册后，自动成为你的下级</p>
                <p>如果你是承兑商，你的下级承兑商产生的交易会给你带来代理分润</p>
                <p>分润自动加到你的保证金余额中</p>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* 邀请列表 */}
        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-base flex items-center gap-2">
              <Users className="w-4 h-4" />
              我邀请的人 ({referrals?.total ?? 0})
            </CardTitle>
          </CardHeader>
          <CardContent>
            {isLoading ? (
              <div className="text-center py-8 text-muted-foreground">加载中...</div>
            ) : referrals?.list?.length > 0 ? (
              <div className="space-y-3">
                {referrals.list.map((item: any) => (
                  <div key={item.user_id} className="flex justify-between items-center py-2 border-b last:border-0">
                    <div>
                      <div className="flex items-center gap-2">
                        <span className="font-medium">{item.username}</span>
                        {item.is_merchant && (
                          <Badge variant="default" className="text-xs">承兑商</Badge>
                        )}
                      </div>
                      {item.phone && (
                        <div className="text-xs text-muted-foreground">{item.phone}</div>
                      )}
                    </div>
                    <div className="text-xs text-muted-foreground">
                      {item.created_at}
                    </div>
                  </div>
                ))}

                {referrals.total > referrals.per_page && (
                  <div className="flex justify-center items-center gap-4 pt-2">
                    <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(p => p - 1)}>
                      <ChevronLeft className="w-4 h-4" /> 上一页
                    </Button>
                    <span className="text-sm text-muted-foreground">
                      {page} / {Math.ceil(referrals.total / referrals.per_page)}
                    </span>
                    <Button variant="outline" size="sm" disabled={page >= Math.ceil(referrals.total / referrals.per_page)} onClick={() => setPage(p => p + 1)}>
                      下一页 <ChevronRight className="w-4 h-4" />
                    </Button>
                  </div>
                )}
              </div>
            ) : (
              <div className="text-center py-8">
                <UserPlus className="w-12 h-12 mx-auto text-muted-foreground/30 mb-2" />
                <div className="text-muted-foreground">还没有邀请记录</div>
                <div className="text-xs text-muted-foreground mt-1">分享邀请码给好友，开始邀请吧</div>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
