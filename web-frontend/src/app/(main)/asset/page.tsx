'use client';

import { useState } from 'react';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
  Wallet, TrendingUp, Lock, CreditCard, ArrowDownToLine, ArrowUpFromLine,
  MapPin, ArrowUpCircle, ArrowDownCircle, ChevronLeft, ChevronRight,
  Search, CalendarDays, Filter, X,
} from 'lucide-react';
import { useMemberAsset } from '@/hooks/api';
import { formatAmount, formatTime } from '@/lib/utils';
import Link from 'next/link';
import { useUserStore } from '@/stores/user';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';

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

const MEMBER_CHANGE_TYPES = [
  { value: '', label: '全部类型' },
  { value: 'ADD', label: '增加' },
  { value: 'DEDUCT', label: '扣除' },
  { value: 'FREEZE', label: '冻结' },
  { value: 'UNFREEZE', label: '解冻' },
];

const MERCHANT_CHANGE_TYPES = [
  { value: '', label: '全部类型' },
  { value: 'DEPOSIT_IN', label: '保证金充入' },
  { value: 'DEPOSIT_OUT', label: '保证金提取' },
  { value: 'ORDER_RELEASE', label: '卖出' },
  { value: 'ORDER_RECEIVE', label: '买入' },
  { value: 'PROFIT', label: '利润分成' },
  { value: 'AGENT_PROFIT', label: '代理分润' },
];

const MEMBER_DEDUCT_TYPES = ['DEDUCT', 'FREEZE'];
const MERCHANT_DEDUCT_TYPES = ['DEPOSIT_OUT', 'ORDER_RELEASE'];

function AssetLogList({
  logs,
  isLoading,
  total,
  page,
  pageSize,
  setPage,
  isDeduct,
}: {
  logs: AssetLog[];
  isLoading: boolean;
  total: number;
  page: number;
  pageSize: number;
  setPage: (p: number | ((prev: number) => number)) => void;
  isDeduct: (t: string) => boolean;
}) {
  if (isLoading) {
    return <div className="text-center py-8 text-muted-foreground">加载中...</div>;
  }
  if (!logs.length) {
    return (
      <div className="text-center py-12">
        <div className="text-4xl mb-2">📊</div>
        <div className="text-muted-foreground">暂无流水记录</div>
      </div>
    );
  }

  const totalPages = Math.ceil(total / pageSize);

  return (
    <>
      <div className="space-y-3">
        {logs.map((log) => {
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
                  <div className="mt-2 pt-2 border-t text-xs text-muted-foreground">{log.remark}</div>
                )}
              </CardContent>
            </Card>
          );
        })}
      </div>

      <div className="flex flex-col items-center gap-2 pt-3 pb-2">
        <div className="text-xs text-muted-foreground">
          共 {total} 条记录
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

function MemberAssetView() {
  const { data: asset, isLoading: assetLoading } = useMemberAsset();
  const [assetTab, setAssetTab] = useState<'all' | 'usdt' | 'cny'>('all');
  const [changeType, setChangeType] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [page, setPage] = useState(1);
  const pageSize = 10;

  const { data, isLoading } = useQuery({
    queryKey: ['asset-logs-member', assetTab, changeType, dateFrom, dateTo, page],
    queryFn: async () => {
      const params: any = { page, per_page: pageSize };
      if (assetTab === 'all') {
        params.asset_type = 'member';
      } else {
        params.asset_type = assetTab;
      }
      if (changeType) params.change_type = changeType;
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      const res = await api.get('/escrow/asset/logs', { params });
      return (res as any).data as { list: AssetLog[]; total: number; page: number; per_page: number };
    },
  });

  const resetFilters = () => {
    setAssetTab('all');
    setChangeType('');
    setDateFrom('');
    setDateTo('');
    setPage(1);
  };

  const hasFilter = changeType || dateFrom || dateTo;

  return (
    <>
      {/* 资产概览 */}
      <Card className="bg-gradient-to-br from-primary/20 to-primary/5">
        <CardContent className="p-6">
          <div className="text-sm text-muted-foreground mb-2">总资产 (USDT)</div>
          <div className="text-3xl font-bold mb-4">
            {assetLoading ? '--' : formatAmount(asset?.usdtBalance || '0', 4)}
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div className="flex items-center gap-2">
              <div className="w-8 h-8 rounded-full bg-buy/20 flex items-center justify-center">
                <TrendingUp className="w-4 h-4 text-buy" />
              </div>
              <div>
                <div className="text-xs text-muted-foreground">可用</div>
                <div className="font-medium">
                  {assetLoading ? '--' : formatAmount(asset?.usdtAvailable || '0', 4)}
                </div>
              </div>
            </div>
            <div className="flex items-center gap-2">
              <div className="w-8 h-8 rounded-full bg-gold/20 flex items-center justify-center">
                <Lock className="w-4 h-4 text-gold" />
              </div>
              <div>
                <div className="text-xs text-muted-foreground">冻结</div>
                <div className="font-medium">
                  {assetLoading ? '--' : formatAmount(asset?.usdtFrozen || '0', 4)}
                </div>
              </div>
            </div>
          </div>
          {asset?.cnyBalance && parseFloat(asset.cnyBalance) > 0 && (
            <div className="mt-4 pt-4 border-t border-white/20">
              <div className="text-sm text-muted-foreground mb-1">CNY 余额</div>
              <div className="text-xl font-bold">{formatAmount(asset.cnyBalance, 2)} CNY</div>
            </div>
          )}
        </CardContent>
      </Card>

      {/* 快捷功能 */}
      <Card>
        <CardHeader className="pb-2">
          <CardTitle className="text-base">快捷功能</CardTitle>
        </CardHeader>
        <CardContent className="grid grid-cols-2 gap-3">
          <Button asChild variant="outline" className="justify-start">
            <Link href="/wallet/deposit"><ArrowDownToLine className="w-4 h-4 mr-2" />充币</Link>
          </Button>
          <Button asChild variant="outline" className="justify-start">
            <Link href="/wallet/withdraw"><ArrowUpFromLine className="w-4 h-4 mr-2" />提币</Link>
          </Button>
          <Button asChild variant="outline" className="justify-start">
            <Link href="/asset/payment-methods"><CreditCard className="w-4 h-4 mr-2" />收款方式</Link>
          </Button>
          <Button asChild variant="outline" className="justify-start">
            <Link href="/asset/usdt-address"><MapPin className="w-4 h-4 mr-2" />收U地址</Link>
          </Button>
        </CardContent>
      </Card>

      {/* 资产流水 - 内嵌完整列表 */}
      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base flex items-center gap-2">
            <Wallet className="w-4 h-4" />
            资产流水
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {/* 资产类型 Tab */}
          <div className="flex gap-2">
            {[
              { value: 'all' as const, label: '全部' },
              { value: 'usdt' as const, label: 'USDT' },
              { value: 'cny' as const, label: 'CNY' },
            ].map((tab) => (
              <Button
                key={tab.value}
                variant={assetTab === tab.value ? 'default' : 'outline'}
                size="sm"
                onClick={() => { setAssetTab(tab.value); setPage(1); }}
              >
                {tab.label}
              </Button>
            ))}
          </div>

          {/* 筛选区 */}
          <div className="space-y-3 bg-muted/30 rounded-lg p-3">
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
              <Filter className="w-4 h-4" />
              <span>筛选条件</span>
              {hasFilter && (
                <Button variant="ghost" size="sm" className="h-6 px-2 ml-auto text-xs" onClick={resetFilters}>
                  <X className="w-3 h-3 mr-1" /> 清除
                </Button>
              )}
            </div>

            <div>
              <label className="text-xs text-muted-foreground mb-1 block">变动类型</label>
              <select
                className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                value={changeType}
                onChange={(e) => { setChangeType(e.target.value); setPage(1); }}
              >
                {MEMBER_CHANGE_TYPES.map((t) => (
                  <option key={t.value} value={t.value}>{t.label}</option>
                ))}
              </select>
            </div>

            <div className="grid grid-cols-2 gap-2">
              <div>
                <label className="text-xs text-muted-foreground mb-1 flex items-center gap-1">
                  <CalendarDays className="w-3 h-3" /> 开始日期
                </label>
                <Input
                  type="date"
                  className="h-9 text-sm"
                  value={dateFrom}
                  onChange={(e) => { setDateFrom(e.target.value); setPage(1); }}
                />
              </div>
              <div>
                <label className="text-xs text-muted-foreground mb-1 flex items-center gap-1">
                  <CalendarDays className="w-3 h-3" /> 结束日期
                </label>
                <Input
                  type="date"
                  className="h-9 text-sm"
                  value={dateTo}
                  onChange={(e) => { setDateTo(e.target.value); setPage(1); }}
                />
              </div>
            </div>
          </div>

          {/* 流水列表 */}
          <AssetLogList
            logs={data?.list || []}
            isLoading={isLoading}
            total={data?.total || 0}
            page={page}
            pageSize={pageSize}
            setPage={setPage}
            isDeduct={(t) => MEMBER_DEDUCT_TYPES.includes(t)}
          />
        </CardContent>
      </Card>
    </>
  );
}

function MerchantAssetView() {
  const { data: merchantInfo, isLoading: infoLoading } = useQuery({
    queryKey: ['merchant-info'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/info');
      return (res as any).data;
    },
  });

  const [changeType, setChangeType] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [page, setPage] = useState(1);
  const pageSize = 10;

  const { data, isLoading } = useQuery({
    queryKey: ['asset-logs-deposit', changeType, dateFrom, dateTo, page],
    queryFn: async () => {
      const params: any = { asset_type: 'deposit', page, per_page: pageSize };
      if (changeType) params.change_type = changeType;
      if (dateFrom) params.date_from = dateFrom;
      if (dateTo) params.date_to = dateTo;
      const res = await api.get('/escrow/asset/logs', { params });
      return (res as any).data as { list: AssetLog[]; total: number; page: number; per_page: number };
    },
  });

  const resetFilters = () => {
    setChangeType('');
    setDateFrom('');
    setDateTo('');
    setPage(1);
  };

  const hasFilter = changeType || dateFrom || dateTo;

  return (
    <>
      {/* 保证金概览 */}
      <Card className="bg-gradient-to-br from-blue-600/20 to-blue-600/5">
        <CardContent className="p-6">
          <div className="text-sm text-muted-foreground mb-2">保证金余额 (USDT)</div>
          <div className="text-3xl font-bold mb-4">
            {infoLoading ? '--' : formatAmount(merchantInfo?.depositAmount || '0', 4)}
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div className="flex items-center gap-2">
              <div className="w-8 h-8 rounded-full bg-green-500/20 flex items-center justify-center">
                <TrendingUp className="w-4 h-4 text-green-600" />
              </div>
              <div>
                <div className="text-xs text-muted-foreground">可用</div>
                <div className="font-medium">
                  {infoLoading ? '--' : formatAmount(merchantInfo?.depositAvailable || '0', 4)}
                </div>
              </div>
            </div>
            <div className="flex items-center gap-2">
              <div className="w-8 h-8 rounded-full bg-orange-500/20 flex items-center justify-center">
                <Lock className="w-4 h-4 text-orange-600" />
              </div>
              <div>
                <div className="text-xs text-muted-foreground">冻结</div>
                <div className="font-medium">
                  {infoLoading ? '--' : formatAmount(merchantInfo?.depositFrozen || '0', 4)}
                </div>
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* 快捷功能 */}
      <Card>
        <CardHeader className="pb-2">
          <CardTitle className="text-base">快捷功能</CardTitle>
        </CardHeader>
        <CardContent className="grid grid-cols-2 gap-3">
          <Button asChild variant="outline" className="justify-start">
            <Link href="/merchant/deposit"><ArrowDownToLine className="w-4 h-4 mr-2" />充值保证金</Link>
          </Button>
          <Button asChild variant="outline" className="justify-start">
            <Link href="/merchant/deposit"><ArrowUpFromLine className="w-4 h-4 mr-2" />提取保证金</Link>
          </Button>
        </CardContent>
      </Card>

      {/* 保证金流水 - 内嵌完整列表 */}
      <Card>
        <CardHeader className="pb-3">
          <CardTitle className="text-base flex items-center gap-2">
            <Wallet className="w-4 h-4" />
            保证金流水
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          {/* 筛选区 */}
          <div className="space-y-3 bg-muted/30 rounded-lg p-3">
            <div className="flex items-center gap-2 text-sm text-muted-foreground">
              <Filter className="w-4 h-4" />
              <span>筛选条件</span>
              {hasFilter && (
                <Button variant="ghost" size="sm" className="h-6 px-2 ml-auto text-xs" onClick={resetFilters}>
                  <X className="w-3 h-3 mr-1" /> 清除
                </Button>
              )}
            </div>

            <div>
              <label className="text-xs text-muted-foreground mb-1 block">变动类型</label>
              <select
                className="w-full h-9 rounded-md border border-input bg-background px-3 text-sm"
                value={changeType}
                onChange={(e) => { setChangeType(e.target.value); setPage(1); }}
              >
                {MERCHANT_CHANGE_TYPES.map((t) => (
                  <option key={t.value} value={t.value}>{t.label}</option>
                ))}
              </select>
            </div>

            <div className="grid grid-cols-2 gap-2">
              <div>
                <label className="text-xs text-muted-foreground mb-1 flex items-center gap-1">
                  <CalendarDays className="w-3 h-3" /> 开始日期
                </label>
                <Input
                  type="date"
                  className="h-9 text-sm"
                  value={dateFrom}
                  onChange={(e) => { setDateFrom(e.target.value); setPage(1); }}
                />
              </div>
              <div>
                <label className="text-xs text-muted-foreground mb-1 flex items-center gap-1">
                  <CalendarDays className="w-3 h-3" /> 结束日期
                </label>
                <Input
                  type="date"
                  className="h-9 text-sm"
                  value={dateTo}
                  onChange={(e) => { setDateTo(e.target.value); setPage(1); }}
                />
              </div>
            </div>
          </div>

          {/* 流水列表 */}
          <AssetLogList
            logs={data?.list || []}
            isLoading={isLoading}
            total={data?.total || 0}
            page={page}
            pageSize={pageSize}
            setPage={setPage}
            isDeduct={(t) => MERCHANT_DEDUCT_TYPES.includes(t)}
          />
        </CardContent>
      </Card>
    </>
  );
}

export default function AssetPage() {
  const role = useUserStore((s) => s.role);

  return (
    <div>
      <Header title={role === 'merchant' ? '保证金资产' : '我的资产'} />
      <div className="p-4 space-y-4">
        {role === 'merchant' ? <MerchantAssetView /> : <MemberAssetView />}
      </div>
    </div>
  );
}
