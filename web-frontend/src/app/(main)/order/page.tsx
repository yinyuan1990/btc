'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { useQuery } from '@tanstack/react-query';
import { Header } from '@/components/layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { formatAmount, formatTime, getOrderStatusText, getOrderStatusColor, getPaymentMethodText } from '@/lib/utils';
import { cn } from '@/lib/utils';
import { RefreshCw } from 'lucide-react';
import type { EscrowOrder } from '@/types';
import api from '@/lib/api';

const ORDER_TYPE_TABS = [
  { value: undefined, label: '全部' },
  { value: 1, label: '买入' },
  { value: 2, label: '卖出' },
];

const STATUS_TABS = [
  { value: undefined, label: '全部' },
  { value: 1, label: '待付款' },
  { value: 2, label: '已付款' },
  { value: 3, label: '已完成' },
  { value: 4, label: '已取消' },
  { value: 5, label: '仲裁中' },
];

function useOrdersFiltered(status?: number, orderType?: number) {
  return useQuery({
    queryKey: ['orders', status, orderType],
    queryFn: async () => {
      const params: Record<string, any> = {};
      if (status !== undefined) params.status = status;
      if (orderType !== undefined) params.order_type = orderType;
      const response: any = await api.get('/escrow/order/list', { params });
      return response.data || { data: [] };
    },
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}

export default function OrderListPage() {
  const router = useRouter();
  const [orderType, setOrderType] = useState<number | undefined>(undefined);
  const [status, setStatus] = useState<number | undefined>(undefined);
  const { data, isLoading, isFetching, refetch } = useOrdersFiltered(status, orderType);

  const orders = data?.data || [];

  return (
    <div>
      <div className="flex items-center justify-between px-4 pt-4">
        <h1 className="text-xl font-bold">我的订单</h1>
        <Button variant="outline" size="sm" onClick={() => refetch()} disabled={isFetching}>
          <RefreshCw className={`h-4 w-4 mr-1 ${isFetching ? 'animate-spin' : ''}`} />
          刷新
        </Button>
      </div>

      {/* 买入/卖出 筛选 */}
      <div className="flex gap-2 px-4 pt-4">
        {ORDER_TYPE_TABS.map((tab) => (
          <button
            key={tab.label}
            onClick={() => setOrderType(tab.value)}
            className={cn(
              'px-4 py-2 rounded-lg text-sm font-medium transition-colors',
              orderType === tab.value
                ? 'bg-primary text-primary-foreground'
                : 'bg-secondary text-muted-foreground'
            )}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* 状态筛选 */}
      <div className="flex gap-2 p-4 pb-2 overflow-x-auto">
        {STATUS_TABS.map((tab) => (
          <button
            key={tab.label}
            onClick={() => setStatus(tab.value)}
            className={cn(
              'px-3 py-1.5 rounded-md text-xs whitespace-nowrap transition-colors border',
              status === tab.value
                ? 'border-primary bg-primary/10 text-primary'
                : 'border-border text-muted-foreground'
            )}
          >
            {tab.label}
          </button>
        ))}
      </div>

      {/* 订单列表 */}
      <div className="p-4 pt-2 space-y-3">
        {isLoading ? (
          <div className="text-center py-8 text-muted-foreground">加载中...</div>
        ) : orders.length ? (
          orders.map((order: EscrowOrder) => (
            <OrderCard
              key={order.id}
              order={order}
              onClick={() => router.push(`/order/${order.id}`)}
            />
          ))
        ) : (
          <div className="text-center py-8 text-muted-foreground">暂无订单</div>
        )}
      </div>
    </div>
  );
}

function OrderCard({ order, onClick }: { order: EscrowOrder; onClick: () => void }) {
  const isMerchant = (order as any).isMerchant === true;
  const myAction = isMerchant
    ? (order.orderType === 1 ? '卖出' : '买入')
    : (order.orderType === 1 ? '买入' : '卖出');
  const isBuyAction = myAction === '买入';

  return (
    <Card className="cursor-pointer hover:border-primary/50 transition-colors" onClick={onClick}>
      <CardContent className="p-4">
        <div className="flex justify-between items-start mb-3">
          <div className="flex items-center gap-2">
            <span className={cn(
              'text-sm font-medium px-2 py-0.5 rounded',
              isBuyAction ? 'bg-blue-500/10 text-blue-600' : 'bg-green-500/10 text-green-600'
            )}>
              {myAction}
            </span>
            {(order as any).source === 'forex' && (
              <span className="text-xs px-1.5 py-0.5 rounded bg-purple-500/10 text-purple-600">外汇</span>
            )}
            <span className="text-xs text-muted-foreground">{order.orderNo}</span>
          </div>
          <span className={cn('text-sm', getOrderStatusColor(order.status))}>
            {getOrderStatusText(order.status)}
          </span>
        </div>

        <div className="flex justify-between items-end">
          <div>
            <div className="text-lg font-bold">{formatAmount(order.usdtAmount)} USDT</div>
            <div className="text-sm text-muted-foreground">
              ¥{formatAmount(order.cnyAmount)} · 单价 {formatAmount(order.price)}
            </div>
            {order.payType && (
              <div className="text-xs text-muted-foreground mt-1">
                {getPaymentMethodText(order.payType)}
              </div>
            )}
          </div>
          <div className="text-xs text-muted-foreground text-right">
            <div>{order.merchant?.user?.username}</div>
            <div>{formatTime(order.createdAt)}</div>
          </div>
        </div>
      </CardContent>
    </Card>
  );
}
