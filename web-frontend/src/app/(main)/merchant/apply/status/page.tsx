'use client';

import { useRouter } from 'next/navigation';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { CheckCircle2, XCircle, Clock, Info } from 'lucide-react';

export default function MerchantApplyStatusPage() {
  const router = useRouter();

  const { data: statusData, isLoading, isFetching } = useQuery({
    queryKey: ['merchant-apply-status'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/apply/status');
      return res.data;
    },
    staleTime: 0,
    refetchOnMount: 'always',
  });

  if (isLoading || isFetching) {
    return (
      <div className="min-h-screen bg-[#0B0E11] flex items-center justify-center">
        <div className="text-gray-400 text-lg">加载中...</div>
      </div>
    );
  }

  if (!statusData?.has_applied) {
    router.push('/merchant/apply');
    return null;
  }

  const application = statusData.data || statusData;
  const status = application.status;
  const statusText = application.status_text || statusData.status_text;
  const adminNote = application.admin_note || statusData.admin_note;

  const statusConfig = {
    0: {
      icon: Clock,
      iconColor: 'text-amber-400',
      accentColor: '#F59E0B',
      badgeBg: 'bg-amber-500/15',
      badgeText: 'text-amber-400',
      badgeBorder: 'border-amber-500/30',
      title: '审核中',
      description: '您的申请正在审核中，请耐心等待',
    },
    1: {
      icon: CheckCircle2,
      iconColor: 'text-emerald-400',
      accentColor: '#10B981',
      badgeBg: 'bg-emerald-500/15',
      badgeText: 'text-emerald-400',
      badgeBorder: 'border-emerald-500/30',
      title: '审核通过',
      description: '恭喜！您的承兑商申请已通过',
    },
    2: {
      icon: XCircle,
      iconColor: 'text-red-400',
      accentColor: '#EF4444',
      badgeBg: 'bg-red-500/15',
      badgeText: 'text-red-400',
      badgeBorder: 'border-red-500/30',
      title: '审核未通过',
      description: '很抱歉，您的申请未通过审核',
    },
  };

  const config = statusConfig[status as keyof typeof statusConfig] || statusConfig[0];
  const StatusIcon = config.icon;

  return (
    <div className="min-h-screen bg-[#0B0E11] p-4 md:p-6">
      <div className="max-w-lg mx-auto space-y-5">
        {/* 状态卡片 */}
        <Card className="bg-[#1A1D29] border-gray-700/50 overflow-hidden">
          <div
            className="h-1.5 w-full"
            style={{ background: `linear-gradient(90deg, ${config.accentColor}, ${config.accentColor}88)` }}
          />
          <div className="p-6 text-center space-y-4">
            <div className="w-16 h-16 mx-auto rounded-full bg-[#0B0E11] flex items-center justify-center">
              <StatusIcon className={`w-9 h-9 ${config.iconColor}`} />
            </div>
            <div>
              <h2 className={`text-2xl font-bold ${config.badgeText}`}>{config.title}</h2>
              <p className="text-gray-400 text-sm mt-1.5">{config.description}</p>
            </div>
            <div className="inline-flex items-center">
              <span className={`px-3 py-1 rounded-full text-xs font-medium ${config.badgeBg} ${config.badgeText} border ${config.badgeBorder}`}>
                {statusText || config.title}
              </span>
            </div>
          </div>
        </Card>

        {/* 详情卡片 */}
        <Card className="bg-[#1A1D29] border-gray-700/50 p-5">
          <h3 className="text-white font-semibold text-base mb-4">申请详情</h3>
          <div className="space-y-3">
            <div className="flex items-center justify-between py-2 border-b border-gray-700/40">
              <span className="text-gray-400 text-sm">申请时间</span>
              <span className="text-white text-sm font-medium">{application.created_at || '未知'}</span>
            </div>
            <div className="flex items-center justify-between py-2 border-b border-gray-700/40">
              <span className="text-gray-400 text-sm">当前状态</span>
              <span className={`text-sm font-semibold ${config.badgeText}`}>{statusText || config.title}</span>
            </div>
            {application.deposit_amount && (
              <div className="flex items-center justify-between py-2 border-b border-gray-700/40">
                <span className="text-gray-400 text-sm">保证金金额</span>
                <span className="text-white text-sm font-medium">{application.deposit_amount} USDT</span>
              </div>
            )}
            {application.updated_at && (
              <div className="flex items-center justify-between py-2">
                <span className="text-gray-400 text-sm">更新时间</span>
                <span className="text-white text-sm font-medium">{application.updated_at}</span>
              </div>
            )}
          </div>
        </Card>

        {/* 管理员备注 */}
        {adminNote && (
          <Card className="bg-[#1A1D29] border-gray-700/50 p-5">
            <Alert className="bg-blue-500/10 border-blue-500/30 text-blue-300">
              <Info className="h-4 w-4 text-blue-400" />
              <AlertDescription>
                <p className="font-semibold text-blue-300 text-sm mb-1">管理员备注</p>
                <p className="text-blue-200/80 text-sm whitespace-pre-wrap">{adminNote}</p>
              </AlertDescription>
            </Alert>
          </Card>
        )}

        {/* 操作按钮 */}
        <div className="space-y-3 pt-2">
          {status === 1 && (
            <>
              <Button
                className="w-full h-12 bg-[#00D9FF] hover:bg-[#00C4E6] text-black font-bold text-base rounded-xl"
                onClick={() => router.push('/merchant')}
              >
                进入承兑商中心
              </Button>
              <Button
                variant="outline"
                className="w-full h-12 border-gray-600 text-gray-300 hover:bg-gray-800 text-base rounded-xl"
                onClick={() => router.push('/')}
              >
                返回首页
              </Button>
            </>
          )}

          {status === 2 && (
            <>
              <Button
                className="w-full h-12 bg-[#00D9FF] hover:bg-[#00C4E6] text-black font-bold text-base rounded-xl"
                onClick={() => router.push('/merchant/apply')}
              >
                重新申请
              </Button>
              <Button
                variant="outline"
                className="w-full h-12 border-gray-600 text-gray-300 hover:bg-gray-800 text-base rounded-xl"
                onClick={() => router.push('/')}
              >
                返回首页
              </Button>
            </>
          )}

          {status === 0 && (
            <Button
              variant="outline"
              className="w-full h-12 border-gray-600 text-gray-300 hover:bg-gray-800 text-base rounded-xl"
              onClick={() => router.push('/')}
            >
              返回首页
            </Button>
          )}
        </div>

        {/* 提示信息 */}
        {status === 0 && (
          <div className="text-center text-gray-500 text-xs space-y-1 pb-4">
            <p>审核时间：1-3个工作日</p>
            <p>如有疑问，请联系客服</p>
          </div>
        )}

        {status === 2 && (
          <div className="text-center text-gray-500 text-xs space-y-1 pb-4">
            <p>请根据管理员备注修改后重新提交申请</p>
            <p>如有疑问，请联系客服</p>
          </div>
        )}
      </div>
    </div>
  );
}
