'use client';

import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import api from '@/lib/api';
import { formatAmount } from '@/lib/utils';
import { Copy, Users, TrendingUp, Wallet, Gift, CheckCircle, Clock, XCircle } from 'lucide-react';

const STATUS_MAP = {
  0: { label: '待审核', icon: Clock, color: 'bg-yellow-100 text-yellow-800' },
  1: { label: '审核通过', icon: CheckCircle, color: 'bg-blue-100 text-blue-800' },
  2: { label: '处理中', icon: Clock, color: 'bg-blue-100 text-blue-800' },
  3: { label: '已完成', icon: CheckCircle, color: 'bg-green-100 text-green-800' },
  4: { label: '已拒绝', icon: XCircle, color: 'bg-red-100 text-red-800' },
};

export default function PromotionPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [activeTab, setActiveTab] = useState('overview');
  const [showWithdrawDialog, setShowWithdrawDialog] = useState(false);
  const [withdrawAmount, setWithdrawAmount] = useState('');
  const [withdrawAddress, setWithdrawAddress] = useState('');

  // 获取推广规则
  const { data: rulesData } = useQuery({
    queryKey: ['promotion-rules'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: any }>('/escrow/promotion/rules');
      return res.data;
    },
  });

  // 获取推广统计
  const { data: statsData, isLoading: statsLoading } = useQuery({
    queryKey: ['promotion-stats'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: any }>('/escrow/promotion/stats');
      return res.data;
    },
  });

  // 获取下级列表
  const [referralLevel, setReferralLevel] = useState(1);
  const { data: referralsData, isLoading: referralsLoading } = useQuery({
    queryKey: ['promotion-referrals', referralLevel],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { list: any[]; total: number } }>('/escrow/promotion/referrals', {
        params: { level: referralLevel },
      });
      return res.data;
    },
    enabled: activeTab === 'referrals',
  });

  // 获取佣金明细
  const [commissionFilters, setCommissionFilters] = useState({ start_date: '', end_date: '' });
  const { data: commissionsData, isLoading: commissionsLoading } = useQuery({
    queryKey: ['promotion-commissions', commissionFilters],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { list: any[]; total: number } }>('/escrow/promotion/commissions', {
        params: commissionFilters,
      });
      return res.data;
    },
    enabled: activeTab === 'commissions',
  });

  // 获取提现记录
  const { data: withdrawalsData, isLoading: withdrawalsLoading } = useQuery({
    queryKey: ['promotion-withdrawals'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { list: any[]; total: number } }>('/escrow/promotion/withdraw/records');
      return res.data;
    },
    enabled: activeTab === 'withdrawals',
  });

  // 申请提现
  const withdrawMutation = useMutation({
    mutationFn: async () => {
      return api.post('/escrow/promotion/withdraw/apply', {
        amount: parseFloat(withdrawAmount),
        to_address: withdrawAddress,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['promotion-stats'] });
      queryClient.invalidateQueries({ queryKey: ['promotion-withdrawals'] });
      setShowWithdrawDialog(false);
      setWithdrawAmount('');
      setWithdrawAddress('');
      toast({
        title: '提现申请已提交',
        description: '请等待审核',
      });
    },
    onError: (error: any) => {
      toast({
        title: '申请失败',
        description: error.response?.data?.message || '请稍后重试',
        variant: 'destructive',
      });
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

  const stats = statsData || {};
  const referralLink = typeof window !== 'undefined' ? `${window.location.origin}/register?ref=${stats.referralCode || ''}` : '';

  return (
    <div className="container mx-auto px-4 py-6 max-w-6xl">
      <h1 className="text-2xl font-bold mb-6">推广中心</h1>

      {/* 推广统计卡片 */}
      {statsLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
          {[1, 2, 3, 4].map((i) => (
            <Skeleton key={i} className="h-32" />
          ))}
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
          <Card className="p-6">
            <div className="flex items-center gap-3 mb-2">
              <Users className="h-5 w-5 text-blue-600" />
              <span className="text-sm text-gray-500">推广人数</span>
            </div>
            <div className="text-2xl font-bold">{stats.totalCount || 0}</div>
            <div className="text-xs text-gray-400 mt-1">
              一级 {stats.level1Count || 0} · 二级 {stats.level2Count || 0}
            </div>
          </Card>

          <Card className="p-6">
            <div className="flex items-center gap-3 mb-2">
              <TrendingUp className="h-5 w-5 text-green-600" />
              <span className="text-sm text-gray-500">累计佣金</span>
            </div>
            <div className="text-2xl font-bold">{formatAmount(stats.totalCommission || 0)} USDT</div>
            <div className="text-xs text-gray-400 mt-1">
              本月 {formatAmount(stats.monthlyCommission || 0)} USDT
            </div>
          </Card>

          <Card className="p-6">
            <div className="flex items-center gap-3 mb-2">
              <Wallet className="h-5 w-5 text-purple-600" />
              <span className="text-sm text-gray-500">可提现余额</span>
            </div>
            <div className="text-2xl font-bold text-green-600">
              {formatAmount(stats.availableCommission || 0)} USDT
            </div>
            <Button
              size="sm"
              className="mt-2 w-full"
              onClick={() => setShowWithdrawDialog(true)}
              disabled={(stats.availableCommission || 0) < 10}
            >
              提现
            </Button>
          </Card>

          <Card className="p-6">
            <div className="flex items-center gap-3 mb-2">
              <Gift className="h-5 w-5 text-orange-600" />
              <span className="text-sm text-gray-500">推广链接</span>
            </div>
            <div className="text-xs font-mono bg-gray-100 p-2 rounded mb-2 break-all">
              {stats.referralCode || '-'}
            </div>
            <Button
              size="sm"
              variant="outline"
              className="w-full"
              onClick={() => handleCopy(referralLink)}
            >
              <Copy className="h-3 w-3 mr-1" />
              复制链接
            </Button>
          </Card>
        </div>
      )}

      {/* Tabs */}
      <Tabs value={activeTab} onValueChange={setActiveTab}>
        <TabsList className="grid w-full grid-cols-4">
          <TabsTrigger value="overview">推广规则</TabsTrigger>
          <TabsTrigger value="referrals">下级列表</TabsTrigger>
          <TabsTrigger value="commissions">佣金明细</TabsTrigger>
          <TabsTrigger value="withdrawals">提现记录</TabsTrigger>
        </TabsList>

        {/* 推广规则 */}
        <TabsContent value="overview">
          <Card className="p-6">
            <h2 className="text-lg font-semibold mb-4">{rulesData?.title || '推广奖励计划'}</h2>
            <p className="text-gray-600 mb-6">{rulesData?.description}</p>

            <div className="space-y-4 mb-6">
              <h3 className="font-semibold">佣金比例</h3>
              {rulesData?.levels?.map((level: any) => (
                <div key={level.level} className="border rounded-lg p-4">
                  <div className="flex items-center justify-between mb-2">
                    <span className="font-medium">{level.name}</span>
                    <Badge className="bg-green-100 text-green-800">{level.rate}</Badge>
                  </div>
                  <p className="text-sm text-gray-600">{level.description}</p>
                </div>
              ))}
            </div>

            <div className="space-y-2">
              <h3 className="font-semibold">提现说明</h3>
              <ul className="list-disc list-inside text-sm text-gray-600 space-y-1">
                {rulesData?.conditions?.map((condition: string, idx: number) => (
                  <li key={idx}>{condition}</li>
                ))}
              </ul>
            </div>
          </Card>
        </TabsContent>

        {/* 下级列表 */}
        <TabsContent value="referrals">
          <Card className="p-6">
            <div className="flex items-center justify-between mb-4">
              <h2 className="text-lg font-semibold">下级列表</h2>
              <div className="flex gap-2">
                <Button
                  variant={referralLevel === 1 ? 'default' : 'outline'}
                  size="sm"
                  onClick={() => setReferralLevel(1)}
                >
                  一级下级
                </Button>
                <Button
                  variant={referralLevel === 2 ? 'default' : 'outline'}
                  size="sm"
                  onClick={() => setReferralLevel(2)}
                >
                  二级下级
                </Button>
              </div>
            </div>

            {referralsLoading ? (
              <div className="space-y-3">
                {[1, 2, 3].map((i) => (
                  <Skeleton key={i} className="h-20" />
                ))}
              </div>
            ) : referralsData?.list && referralsData.list.length > 0 ? (
              <div className="space-y-3">
                {referralsData.list.map((referral: any) => (
                  <div key={referral.id} className="border rounded-lg p-4">
                    <div className="flex items-center justify-between">
                      <div>
                        <div className="font-medium">{referral.username}</div>
                        <div className="text-sm text-gray-500">{referral.phone}</div>
                        <div className="text-xs text-gray-400 mt-1">
                          注册时间：{new Date(referral.registeredAt).toLocaleDateString('zh-CN')}
                        </div>
                      </div>
                      <div className="text-right">
                        <div className="text-sm text-gray-500">累计贡献佣金</div>
                        <div className="text-lg font-semibold text-green-600">
                          {formatAmount(referral.totalCommission)} USDT
                        </div>
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <div className="text-center text-gray-400 py-8">暂无下级</div>
            )}
          </Card>
        </TabsContent>

        {/* 佣金明细 */}
        <TabsContent value="commissions">
          <Card className="p-6">
            <div className="flex items-center justify-between mb-4">
              <h2 className="text-lg font-semibold">佣金明细</h2>
              <div className="flex gap-2">
                <Input
                  type="date"
                  placeholder="开始日期"
                  value={commissionFilters.start_date}
                  onChange={(e) => setCommissionFilters({ ...commissionFilters, start_date: e.target.value })}
                  className="w-40"
                />
                <Input
                  type="date"
                  placeholder="结束日期"
                  value={commissionFilters.end_date}
                  onChange={(e) => setCommissionFilters({ ...commissionFilters, end_date: e.target.value })}
                  className="w-40"
                />
              </div>
            </div>

            {commissionsLoading ? (
              <div className="space-y-3">
                {[1, 2, 3].map((i) => (
                  <Skeleton key={i} className="h-20" />
                ))}
              </div>
            ) : commissionsData?.list && commissionsData.list.length > 0 ? (
              <div className="space-y-3">
                {commissionsData.list.map((commission: any) => (
                  <div key={commission.id} className="border rounded-lg p-4">
                    <div className="flex items-center justify-between">
                      <div>
                        <div className="font-medium">+{formatAmount(commission.amount)} USDT</div>
                        <div className="text-sm text-gray-500">
                          来自：{commission.from_username || '用户'}
                        </div>
                        <div className="text-xs text-gray-400 mt-1">
                          {new Date(commission.created_at).toLocaleString('zh-CN')}
                        </div>
                      </div>
                      <div className="text-right text-sm">
                        {commission.remark && (
                          <div className="text-gray-500">{commission.remark}</div>
                        )}
                        {commission.trade_amount && (
                          <div className="text-gray-400">
                            交易额：{formatAmount(commission.trade_amount)} · 比例：{commission.rate}%
                          </div>
                        )}
                      </div>
                    </div>
                  </div>
                ))}
              </div>
            ) : (
              <div className="text-center text-gray-400 py-8">暂无佣金记录</div>
            )}
          </Card>
        </TabsContent>

        {/* 提现记录 */}
        <TabsContent value="withdrawals">
          <Card className="p-6">
            <h2 className="text-lg font-semibold mb-4">提现记录</h2>

            {withdrawalsLoading ? (
              <div className="space-y-3">
                {[1, 2, 3].map((i) => (
                  <Skeleton key={i} className="h-20" />
                ))}
              </div>
            ) : withdrawalsData?.list && withdrawalsData.list.length > 0 ? (
              <div className="space-y-3">
                {withdrawalsData.list.map((withdrawal: any) => {
                  const statusInfo = STATUS_MAP[withdrawal.status as keyof typeof STATUS_MAP];
                  const StatusIcon = statusInfo.icon;

                  return (
                    <div key={withdrawal.id} className="border rounded-lg p-4">
                      <div className="flex items-center justify-between mb-2">
                        <div className="flex items-center gap-2">
                          <span className="font-medium">-{formatAmount(withdrawal.amount)} USDT</span>
                          <Badge className={statusInfo.color}>
                            <StatusIcon className="h-3 w-3 mr-1" />
                            {statusInfo.label}
                          </Badge>
                        </div>
                      </div>
                      <div className="text-sm text-gray-600 space-y-1">
                        <div>地址：{withdrawal.to_address.substring(0, 20)}...</div>
                        <div>手续费：{formatAmount(withdrawal.fee)} USDT · 实际到账：{formatAmount(withdrawal.actual_amount)} USDT</div>
                        {withdrawal.txid && <div>TXID：{withdrawal.txid.substring(0, 20)}...</div>}
                        {withdrawal.reject_reason && (
                          <div className="text-red-600">拒绝原因：{withdrawal.reject_reason}</div>
                        )}
                        <div className="text-gray-400">{new Date(withdrawal.created_at).toLocaleString('zh-CN')}</div>
                      </div>
                    </div>
                  );
                })}
              </div>
            ) : (
              <div className="text-center text-gray-400 py-8">暂无提现记录</div>
            )}
          </Card>
        </TabsContent>
      </Tabs>

      {/* 提现对话框 */}
      <Dialog open={showWithdrawDialog} onOpenChange={setShowWithdrawDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>申请佣金提现</DialogTitle>
            <DialogDescription>
              可提现余额：{formatAmount(stats.availableCommission || 0)} USDT
            </DialogDescription>
          </DialogHeader>

          <div className="space-y-4">
            <div>
              <Label htmlFor="amount">提现金额 *</Label>
              <Input
                id="amount"
                type="text"
                inputMode="decimal"
                placeholder="最小提现金额 10 USDT"
                value={withdrawAmount}
                onChange={(e) => {
                  const v = e.target.value;
                  if (v === '' || /^\d*\.?\d*$/.test(v)) setWithdrawAmount(v);
                }}
              />
              <div className="text-sm text-gray-500 mt-1">
                手续费：0.5 USDT · 实际到账：{Math.max(0, parseFloat(withdrawAmount || '0') - 0.5).toFixed(2)} USDT
              </div>
            </div>

            <div>
              <Label htmlFor="address">提币地址 *</Label>
              <Input
                id="address"
                placeholder="请输入TRON地址（T开头）"
                value={withdrawAddress}
                onChange={(e) => setWithdrawAddress(e.target.value)}
              />
            </div>
          </div>

          <DialogFooter>
            <Button variant="outline" onClick={() => setShowWithdrawDialog(false)}>
              取消
            </Button>
            <Button
              onClick={() => withdrawMutation.mutate()}
              disabled={withdrawMutation.isPending || !withdrawAmount || !withdrawAddress}
            >
              {withdrawMutation.isPending ? '提交中...' : '确认提现'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
