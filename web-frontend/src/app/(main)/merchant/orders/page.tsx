'use client';

import { useState, useRef, useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { Input } from '@/components/ui/input';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from '@/components/ui/dialog';
import { useReleaseUsdt } from '@/hooks/api/order';
import { formatAmount, formatUsdt, getPaymentMethodText } from '@/lib/utils';
import { cn } from '@/lib/utils';
import { Clock, CheckCircle, XCircle, AlertCircle, Loader2, ShieldAlert, CircleDollarSign, UserCheck, CalendarDays, RefreshCw } from 'lucide-react';
import api from '@/lib/api';

function getTodayStr() {
  const d = new Date();
  return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function getDateOffsetStr(offset: number) {
  const d = new Date();
  d.setDate(d.getDate() + offset);
  return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

const DATE_QUICK_OPTIONS = [
  { label: '今天', from: () => getTodayStr(), to: () => getTodayStr() },
  { label: '昨天', from: () => getDateOffsetStr(-1), to: () => getDateOffsetStr(-1) },
  { label: '前天', from: () => getDateOffsetStr(-2), to: () => getDateOffsetStr(-2) },
  { label: '近7天', from: () => getDateOffsetStr(-6), to: () => getTodayStr() },
  { label: '全部', from: () => '', to: () => '' },
];

const ORDER_TYPE_TABS = [
  { value: undefined, label: '全部' },
  { value: 2, label: '买入' },
  { value: 1, label: '卖出' },
];

const STATUS_TABS = [
  { value: undefined, label: '全部' },
  { value: 1, label: '等待买家付款' },
  { value: 2, label: '已付款' },
  { value: 3, label: '已完成' },
  { value: 4, label: '已取消' },
  { value: 5, label: '仲裁中' },
];

const STATUS_CONFIG: Record<number, { label: string; dotColor: string; bgColor: string; textColor: string; icon: any }> = {
  0: { label: '待匹配', dotColor: 'bg-gray-400', bgColor: 'bg-gray-100', textColor: 'text-gray-700', icon: Clock },
  1: { label: '待付款', dotColor: 'bg-yellow-500', bgColor: 'bg-yellow-50', textColor: 'text-yellow-700', icon: Clock },
  2: { label: '已付款', dotColor: 'bg-blue-500', bgColor: 'bg-blue-50', textColor: 'text-blue-700', icon: AlertCircle },
  3: { label: '已完成', dotColor: 'bg-green-500', bgColor: 'bg-green-50', textColor: 'text-green-700', icon: CheckCircle },
  4: { label: '已取消', dotColor: 'bg-gray-500', bgColor: 'bg-gray-100', textColor: 'text-gray-600', icon: XCircle },
  5: { label: '仲裁中', dotColor: 'bg-red-500', bgColor: 'bg-red-50', textColor: 'text-red-700', icon: AlertCircle },
};

function useMerchantOrdersFiltered(status?: number, orderType?: number, dateFrom?: string, dateTo?: string) {
  return useQuery({
    queryKey: ['merchant-orders', status, orderType, dateFrom, dateTo],
    queryFn: async () => {
      const params: Record<string, any> = { role: 'merchant' };
      if (status !== undefined) params.status = status;
      if (orderType !== undefined) params.order_type = orderType;
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      const response: any = await api.get('/escrow/order/list', { params });
      return response.data?.data || response.data || [];
    },
    refetchInterval: 15_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}

export default function MerchantOrdersPage() {
  const router = useRouter();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [orderType, setOrderType] = useState<number | undefined>(undefined);
  const [status, setStatus] = useState<number | undefined>(undefined);
  const [dateFrom, setDateFrom] = useState(getTodayStr());
  const [dateTo, setDateTo] = useState(getTodayStr());
  const [activeDateLabel, setActiveDateLabel] = useState('今天');
  const [showCustomDate, setShowCustomDate] = useState(false);
  const [releasingOrderId, setReleasingOrderId] = useState<number | null>(null);
  const [releaseDialogOpen, setReleaseDialogOpen] = useState(false);
  const [releaseTargetId, setReleaseTargetId] = useState<number | null>(null);
  const [releaseTargetOrder, setReleaseTargetOrder] = useState<any>(null);
  const [payPassword, setPayPassword] = useState('');
  const prevPendingCount = useRef(0);

  const { data: orders, isLoading, isFetching, refetch } = useMerchantOrdersFiltered(status, orderType, dateFrom, dateTo);
  const { data: pendingOrders } = useMerchantOrdersFiltered(2);
  const releaseUsdt = useReleaseUsdt();

  useEffect(() => {
    if (!pendingOrders || !Array.isArray(pendingOrders)) return;
    const count = pendingOrders.length;
    if (count > prevPendingCount.current && prevPendingCount.current > 0) {
      try {
        const ctx = new AudioContext();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.frequency.value = 880;
        gain.gain.value = 0.3;
        osc.start();
        osc.stop(ctx.currentTime + 0.15);
        setTimeout(() => {
          const osc2 = ctx.createOscillator();
          const gain2 = ctx.createGain();
          osc2.connect(gain2);
          gain2.connect(ctx.destination);
          osc2.frequency.value = 1100;
          gain2.gain.value = 0.3;
          osc2.start();
          osc2.stop(ctx.currentTime + 0.2);
        }, 180);
      } catch {}
      toast({ title: '新订单提醒', description: '您有新的待处理订单' });
    }
    prevPendingCount.current = count;
  }, [pendingOrders]);

  const openReleaseDialog = (orderId: number, order: any) => {
    setReleaseTargetId(orderId);
    setReleaseTargetOrder(order);
    setPayPassword('');
    setReleaseDialogOpen(true);
  };

  const handleRelease = async () => {
    if (!releaseTargetId || !payPassword || payPassword.length !== 6) return;
    try {
      await releaseUsdt.mutateAsync({ orderId: releaseTargetId, payPassword });
      setReleaseDialogOpen(false);
      setPayPassword('');
      toast({ title: '释放成功', description: 'USDT 已释放给买家' });
      queryClient.invalidateQueries({ queryKey: ['merchant-orders'] });
    } catch (error) {
      toast({
        title: '释放失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    } finally {
      setReleaseTargetId(null);
      setPayPassword('');
    }
  };

  const orderList = Array.isArray(orders) ? orders : [];
  const pendingCount = Array.isArray(pendingOrders) ? pendingOrders.length : 0;

  return (
    <div className="container mx-auto px-4 py-6 max-w-6xl">
      <div className="flex items-center justify-between mb-4">
        <h1 className="text-2xl font-bold">承兑商订单</h1>
        <div className="flex items-center gap-2">
          {pendingCount > 0 && (
            <Badge variant="destructive" className="text-sm px-3 py-1">
              {pendingCount} 笔待放币
            </Badge>
          )}
          <Button variant="outline" size="sm" onClick={() => refetch()} disabled={isFetching}>
            <RefreshCw className={cn("h-4 w-4 mr-1", isFetching && "animate-spin")} />
            刷新
          </Button>
        </div>
      </div>

      {/* 买入/卖出 筛选 */}
      <div className="flex gap-2 mb-3">
        {ORDER_TYPE_TABS.map((tab) => (
          <button
            key={tab.label}
            onClick={() => setOrderType(tab.value)}
            className={cn(
              'px-4 py-2 rounded-lg text-sm font-medium transition-colors',
              orderType === tab.value
                ? 'bg-primary text-primary-foreground'
                : 'bg-secondary text-muted-foreground hover:text-foreground'
            )}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* 状态筛选 */}
      <div className="flex gap-2 mb-3 overflow-x-auto pb-1">
        {STATUS_TABS.map((tab) => (
          <button
            key={tab.label}
            onClick={() => setStatus(tab.value)}
            className={cn(
              'px-3 py-1.5 rounded-md text-xs whitespace-nowrap transition-colors border',
              status === tab.value
                ? 'border-primary bg-primary/10 text-primary'
                : 'border-border text-muted-foreground hover:text-foreground hover:border-foreground/30'
            )}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* 日期筛选 */}
      <div className="mb-4 space-y-2">
        <div className="flex gap-2 overflow-x-auto pb-1">
          {DATE_QUICK_OPTIONS.map((opt) => (
            <button
              key={opt.label}
              onClick={() => {
                setDateFrom(opt.from());
                setDateTo(opt.to());
                setActiveDateLabel(opt.label);
                setShowCustomDate(false);
              }}
              className={cn(
                'px-3 py-1.5 rounded-md text-xs whitespace-nowrap transition-colors border',
                activeDateLabel === opt.label && !showCustomDate
                  ? 'border-primary bg-primary/10 text-primary'
                  : 'border-border text-muted-foreground hover:text-foreground hover:border-foreground/30'
              )}
            >
              {opt.label}
            </button>
          ))}
          <button
            onClick={() => { setShowCustomDate(!showCustomDate); setActiveDateLabel(''); }}
            className={cn(
              'px-3 py-1.5 rounded-md text-xs whitespace-nowrap transition-colors border flex items-center gap-1',
              showCustomDate
                ? 'border-primary bg-primary/10 text-primary'
                : 'border-border text-muted-foreground hover:text-foreground hover:border-foreground/30'
            )}
          >
            <CalendarDays className="w-3 h-3" /> 自定义
          </button>
        </div>
        {showCustomDate && (
          <div className="flex items-center gap-2">
            <input
              type="date"
              className="flex-1 h-9 rounded-md border border-input bg-background px-3 text-sm"
              value={dateFrom}
              onChange={(e) => { setDateFrom(e.target.value); setActiveDateLabel(''); }}
            />
            <span className="text-muted-foreground text-sm">至</span>
            <input
              type="date"
              className="flex-1 h-9 rounded-md border border-input bg-background px-3 text-sm"
              value={dateTo}
              onChange={(e) => { setDateTo(e.target.value); setActiveDateLabel(''); }}
            />
          </div>
        )}
        {(dateFrom || dateTo) && (
          <div className="text-xs text-muted-foreground">
            当前范围：{dateFrom || '不限'} ~ {dateTo || '不限'}
          </div>
        )}
      </div>

      {/* 订单列表 */}
      {isLoading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {[1, 2, 3, 4].map((i) => (
            <Card key={i} className="p-4"><Skeleton className="h-48 w-full" /></Card>
          ))}
        </div>
      ) : orderList.length > 0 ? (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          {orderList.map((order: any) => {
            const sc = STATUS_CONFIG[order.status as number] || STATUS_CONFIG[0];
            const StatusIcon = sc.icon;
            const isActive = order.status === 1 || order.status === 2;
            return (
              <Card key={order.id} className={`p-4 hover:shadow-md transition-shadow ${isActive ? 'ring-2 ring-primary/20' : ''}`}>
                {/* 顶部状态栏 */}
                <div className={`flex items-center justify-between rounded-lg px-4 py-2.5 mb-3 ${sc.bgColor}`}>
                  <div className="flex items-center gap-2.5">
                    <StatusIcon className={`h-5 w-5 ${sc.textColor}`} />
                    <span className={`text-base font-bold ${sc.textColor}`}>
                      {order.status === 1 && order.orderType === 1 ? '等待买家付款' : sc.label}
                    </span>
                  </div>
                  <span className={`inline-flex items-center rounded-md px-3 py-1 text-sm font-bold text-white ${order.orderType === 2 ? 'bg-blue-600' : 'bg-green-600'}`}>
                    {order.orderType === 2 ? '买入' : '卖出'}
                  </span>
                </div>

                <div className="space-y-2 mb-4">
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">订单号</span>
                    <span className="text-sm font-mono">{order.orderNo}</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">会员</span>
                    <span className="text-sm font-medium">{order.member?.user?.username || '未知'}</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">数量</span>
                    <span className="text-lg font-bold text-primary">
                      {formatUsdt(order.merchantUsdtAmount || order.usdtAmount)} USDT
                    </span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">汇率</span>
                    <span className="text-sm font-medium">¥{formatAmount(order.listingPrice || order.price)}</span>
                  </div>
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">CNY</span>
                    <span className="text-sm">¥{formatAmount(order.cnyAmount)}</span>
                  </div>
                  {order.payType && (
                    <div className="flex justify-between">
                      <span className="text-sm text-muted-foreground">支付方式</span>
                      <span className="text-sm">{getPaymentMethodText(order.payType)}</span>
                    </div>
                  )}
                  {order.fee > 0 && (
                    <div className="flex justify-between">
                      <span className="text-sm text-muted-foreground">手续费</span>
                      <span className="text-sm text-amber-600">{formatUsdt(order.fee)} USDT</span>
                    </div>
                  )}
                  <div className="flex justify-between">
                    <span className="text-sm text-muted-foreground">创建时间</span>
                    <span className="text-sm text-muted-foreground">
                      {new Date(order.createdAt).toLocaleString('zh-CN')}
                    </span>
                  </div>
                </div>

                <div className="flex gap-2">
                  <Button variant="outline" className="flex-1"
                    onClick={() => router.push(`/order/${order.id}`)}>
                    查看详情
                  </Button>
                  {order.status === 2 && (
                    <Button className="flex-1"
                      onClick={() => openReleaseDialog(order.id, order)}
                      disabled={releasingOrderId !== null}>
                      {releasingOrderId === order.id ? (
                        <><Loader2 className="animate-spin h-4 w-4 mr-1" /> 释放中...</>
                      ) : '释放 USDT'}
                    </Button>
                  )}
                </div>
              </Card>
            );
          })}
        </div>
      ) : (
        <Card className="p-12 text-center">
          <p className="text-muted-foreground">暂无订单</p>
        </Card>
      )}

      <Dialog open={releaseDialogOpen} onOpenChange={setReleaseDialogOpen}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle className="text-xl">确认释放 USDT</DialogTitle>
          </DialogHeader>

          <div className="space-y-4">
            {/* 对账确认项 */}
            <div className="rounded-lg border-2 border-orange-200 bg-orange-50 p-4 space-y-3">
              <p className="font-bold text-orange-800 text-base">请逐项核实后再放币：</p>

              <div className="flex gap-2">
                <span className="text-orange-700 font-bold shrink-0">1.</span>
                <p className="text-sm text-orange-900">
                  <strong>付款人姓名</strong>：必须与平台订单姓名一致<br />
                  <span className="text-orange-600">（如不一致，请勿放币）</span>
                </p>
              </div>

              <div className="flex gap-2">
                <span className="text-orange-700 font-bold shrink-0">2.</span>
                <p className="text-sm text-orange-900">
                  订单金额 <strong className="text-lg text-red-600">¥{releaseTargetOrder ? formatAmount(releaseTargetOrder.cnyAmount) : '--'}</strong>，请打开对应收款APP，<strong>到账金额必须与订单金额一致</strong>
                </p>
              </div>

              <div className="flex gap-2">
                <span className="text-orange-700 font-bold shrink-0">3.</span>
                <p className="text-sm text-orange-900">
                  确认资金已<strong>实际到账</strong>（非短信/截图）
                </p>
              </div>
            </div>

            {/* 风险提示 */}
            <div className="rounded-lg border border-red-300 bg-red-50 p-3">
              <p className="text-sm font-bold text-red-700 mb-1">风险提示</p>
              <ul className="text-xs text-red-600 space-y-1 list-disc list-inside">
                <li>未到账放币造成损失需自行承担</li>
                <li>谨防伪造截图、延迟到账、撤回交易</li>
              </ul>
            </div>

            {/* 密码输入居中 */}
            <div className="flex flex-col items-center pt-2">
              <label className="text-sm font-medium text-muted-foreground mb-2">请输入6位支付密码</label>
              <input
                type="password"
                inputMode="numeric"
                maxLength={6}
                value={payPassword}
                onChange={(e) => setPayPassword(e.target.value.replace(/\D/g, ''))}
                onKeyDown={(e) => e.key === 'Enter' && payPassword.length === 6 && handleRelease()}
                placeholder="······"
                className="h-12 w-48 rounded-lg border-2 border-input bg-background text-center text-2xl tracking-[0.5em] font-mono focus:border-primary focus:outline-none"
                autoFocus
              />
            </div>
          </div>

          <DialogFooter className="gap-2 sm:gap-0">
            <Button variant="outline" onClick={() => { setReleaseDialogOpen(false); setPayPassword(''); }}>取消</Button>
            <Button
              onClick={handleRelease}
              disabled={releaseUsdt.isPending || payPassword.length !== 6}
            >
              {releaseUsdt.isPending ? '处理中...' : '确认释放'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
