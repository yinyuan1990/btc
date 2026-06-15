'use client';

import { useState } from 'react';
import { Header } from '@/components/layout';
import { Card, CardContent } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatAmount, formatTime } from '@/lib/utils';
import { useUserStore } from '@/stores/user';
import { useSearchParams } from 'next/navigation';
import { ArrowUpCircle, ArrowDownCircle, ChevronLeft, ChevronRight } from 'lucide-react';

interface AssetLog {
  id: number;
  asset_type: string;
  change_type: string;
  change_type_text: string;
  amount: string;
  balance_before: string;
  balance_after: string;
  remark: string;
  order_id: number | null;
  created_at: string;
}

const MEMBER_DEDUCT_TYPES = ['DEDUCT', 'FREEZE'];
const MERCHANT_DEDUCT_TYPES = ['DEPOSIT_OUT', 'ORDER_RELEASE'];

function MemberHistoryView() {
  const [activeTab, setActiveTab] = useState<'all' | 'usdt' | 'cny'>('all');
  const [page, setPage] = useState(1);
  const pageSize = 10;

  const { data, isLoading } = useQuery({
    queryKey: ['asset-logs-member', activeTab, page],
    queryFn: async () => {
      const params: any = { page, per_page: pageSize };
      if (activeTab === 'all') {
        params.asset_type = 'member';
      } else {
        params.asset_type = activeTab;
      }
      const res = await api.get('/escrow/asset/logs', { params });
      return (res as any).data as { list: AssetLog[]; total: number; page: number; per_page: number };
    },
  });

  return (
    <Tabs value={activeTab} onValueChange={(v) => { setActiveTab(v as any); setPage(1); }}>
      <TabsList className="grid w-full grid-cols-3">
        <TabsTrigger value="all">全部</TabsTrigger>
        <TabsTrigger value="usdt">USDT</TabsTrigger>
        <TabsTrigger value="cny">CNY</TabsTrigger>
      </TabsList>

      <TabsContent value={activeTab} className="space-y-3 mt-4">
        <LogList
          data={data}
          isLoading={isLoading}
          isDeduct={(t) => MEMBER_DEDUCT_TYPES.includes(t)}
          page={page}
          setPage={setPage}
        />
      </TabsContent>
    </Tabs>
  );
}

function MerchantHistoryView() {
  const [activeTab, setActiveTab] = useState<'all' | 'order' | 'profit' | 'deposit'>('all');
  const [page, setPage] = useState(1);
  const pageSize = 10;

  const { data, isLoading } = useQuery({
    queryKey: ['asset-logs-deposit', activeTab, page],
    queryFn: async () => {
      const params: any = { asset_type: 'deposit', page, per_page: pageSize };
      if (activeTab === 'order') {
        params.change_type = 'ORDER_RELEASE,ORDER_RECEIVE';
      } else if (activeTab === 'profit') {
        params.change_type = 'PROFIT,AGENT_PROFIT,GA_PROFIT';
      } else if (activeTab === 'deposit') {
        params.change_type = 'DEPOSIT_IN,DEPOSIT_OUT';
      }
      const res = await api.get('/escrow/asset/logs', { params });
      return (res as any).data as { list: AssetLog[]; total: number; page: number; per_page: number };
    },
  });

  return (
    <Tabs value={activeTab} onValueChange={(v) => { setActiveTab(v as any); setPage(1); }}>
      <TabsList className="grid w-full grid-cols-4">
        <TabsTrigger value="all">全部</TabsTrigger>
        <TabsTrigger value="order">订单</TabsTrigger>
        <TabsTrigger value="profit">分润</TabsTrigger>
        <TabsTrigger value="deposit">充提</TabsTrigger>
      </TabsList>

      <TabsContent value={activeTab} className="space-y-3 mt-4">
        <LogList
          data={data}
          isLoading={isLoading}
          isDeduct={(t) => MERCHANT_DEDUCT_TYPES.includes(t)}
          page={page}
          setPage={setPage}
        />
      </TabsContent>
    </Tabs>
  );
}

function LogList({
  data,
  isLoading,
  isDeduct,
  page,
  setPage,
}: {
  data: { list: AssetLog[]; total: number; per_page: number } | undefined;
  isLoading: boolean;
  isDeduct: (changeType: string) => boolean;
  page: number;
  setPage: (p: number | ((prev: number) => number)) => void;
}) {
  if (isLoading) {
    return <div className="text-center py-8 text-muted-foreground">加载中...</div>;
  }

  if (!data?.list?.length) {
    return (
      <div className="text-center py-12">
        <div className="text-4xl mb-2">📊</div>
        <div className="text-muted-foreground">暂无流水记录</div>
      </div>
    );
  }

  const totalPages = Math.ceil(data.total / data.per_page);

  return (
    <>
      {data.list.map((log) => {
        const minus = isDeduct(log.change_type);
        return (
          <Card key={log.id}>
            <CardContent className="p-4">
              <div className="flex justify-between items-start mb-2">
                <div className="flex items-center gap-2">
                  {minus ? (
                    <ArrowDownCircle className="w-5 h-5 text-red-600 flex-shrink-0" />
                  ) : (
                    <ArrowUpCircle className="w-5 h-5 text-green-600 flex-shrink-0" />
                  )}
                  <div>
                    <div className="font-medium">{log.change_type_text}</div>
                    <div className="text-xs text-muted-foreground">{formatTime(log.created_at)}</div>
                  </div>
                </div>
                <Badge variant={log.asset_type === 'deposit' ? 'outline' : log.asset_type === 'usdt' ? 'default' : 'secondary'}>
                  {log.asset_type === 'deposit' ? '保证金' : log.asset_type.toUpperCase()}
                </Badge>
              </div>

              <div className="flex justify-between items-center">
                <div>
                  <div className="text-xs text-muted-foreground mb-1">变动金额</div>
                  <div className={`text-lg font-bold ${minus ? 'text-red-600' : 'text-green-600'}`}>
                    {minus ? '-' : '+'}
                    {formatAmount(log.amount, log.asset_type === 'cny' ? 2 : 4)}{' '}
                    {log.asset_type === 'deposit' ? 'USDT' : log.asset_type.toUpperCase()}
                  </div>
                </div>
                <div className="text-right">
                  <div className="text-xs text-muted-foreground mb-1">余额</div>
                  <div className="text-sm font-semibold">
                    {formatAmount(log.balance_after, log.asset_type === 'cny' ? 2 : 4)}{' '}
                    {log.asset_type === 'deposit' ? 'USDT' : log.asset_type.toUpperCase()}
                  </div>
                </div>
              </div>

              {log.remark && (
                <div className="mt-2 pt-2 border-t text-xs text-muted-foreground">
                  {log.remark}
                </div>
              )}
            </CardContent>
          </Card>
        );
      })}

      <div className="flex flex-col items-center gap-2 pt-3 pb-2">
        <div className="text-xs text-muted-foreground">
          共 {data.total} 条记录
          {totalPages > 1 && <span className="ml-1">· 第 {page}/{totalPages} 页</span>}
        </div>
        {totalPages > 1 && (
          <div className="flex items-center gap-3">
            <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
              <ChevronLeft className="w-4 h-4 mr-1" /> 上一页
            </Button>
            <Button variant="outline" size="sm" disabled={page >= totalPages} onClick={() => setPage((p) => p + 1)}>
              下一页 <ChevronRight className="w-4 h-4 ml-1" />
            </Button>
          </div>
        )}
      </div>
    </>
  );
}

export default function AssetHistoryPage() {
  const role = useUserStore((s) => s.role);
  const searchParams = useSearchParams();
  const typeParam = searchParams.get('type');
  const isMerchant = role === 'merchant' || typeParam === 'deposit';

  return (
    <div>
      <Header title={isMerchant ? '保证金流水' : '资产流水'} />
      <div className="p-4">
        {isMerchant ? <MerchantHistoryView /> : <MemberHistoryView />}
      </div>
    </div>
  );
}
