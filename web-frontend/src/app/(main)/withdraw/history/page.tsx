'use client';

import { Header } from '@/components/layout';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatAmount, formatTime } from '@/lib/utils';
import { Clock, CheckCircle, XCircle, ArrowRight } from 'lucide-react';
import { useState } from 'react';

interface WithdrawRecord {
  id: number;
  type: 'usdt' | 'cny';
  amount: string;
  fee: string;
  actualAmount: string;
  status: 'pending' | 'approved' | 'rejected';
  address?: string;
  bankName?: string;
  bankAccount?: string;
  accountName?: string;
  rejectReason?: string;
  createdAt: string;
  reviewedAt?: string;
  txid?: string;
}

export default function WithdrawHistoryPage() {
  const [activeTab, setActiveTab] = useState<'all' | 'usdt' | 'cny'>('all');

  const { data: records, isLoading } = useQuery({
    queryKey: ['withdraw-history'],
    queryFn: async () => {
      const response = await api.get<{ data: { list: WithdrawRecord[] } }>('/escrow/withdraw/list');
      return response.data.data.list;
    },
  });

  const filteredRecords = records?.filter((record) => {
    if (activeTab === 'all') return true;
    return record.type === activeTab;
  });

  const getStatusBadge = (status: string) => {
    switch (status) {
      case 'pending':
        return (
          <Badge variant="secondary" className="flex items-center gap-1">
            <Clock className="w-3 h-3" />
            审核中
          </Badge>
        );
      case 'approved':
        return (
          <Badge variant="default" className="flex items-center gap-1 bg-green-500">
            <CheckCircle className="w-3 h-3" />
            已完成
          </Badge>
        );
      case 'rejected':
        return (
          <Badge variant="destructive" className="flex items-center gap-1">
            <XCircle className="w-3 h-3" />
            已拒绝
          </Badge>
        );
      default:
        return null;
    }
  };

  return (
    <div>
      <Header title="提现记录" />

      <div className="p-4">
        <Tabs value={activeTab} onValueChange={(v) => setActiveTab(v as any)}>
          <TabsList className="grid w-full grid-cols-3">
            <TabsTrigger value="all">全部</TabsTrigger>
            <TabsTrigger value="usdt">USDT</TabsTrigger>
            <TabsTrigger value="cny">CNY</TabsTrigger>
          </TabsList>

          <TabsContent value={activeTab} className="space-y-3 mt-4">
            {isLoading ? (
              <div className="text-center py-8 text-muted-foreground">加载中...</div>
            ) : filteredRecords && filteredRecords.length > 0 ? (
              filteredRecords.map((record) => (
                <Card key={record.id}>
                  <CardContent className="p-4">
                    <div className="flex justify-between items-start mb-3">
                      <div>
                        <div className="font-medium text-lg">
                          {record.type === 'usdt' ? 'USDT提现' : 'CNY提现'}
                        </div>
                        <div className="text-sm text-muted-foreground">
                          {formatTime(record.createdAt)}
                        </div>
                      </div>
                      {getStatusBadge(record.status)}
                    </div>

                    <div className="space-y-2 text-sm">
                      <div className="flex justify-between">
                        <span className="text-muted-foreground">提现金额</span>
                        <span className="font-medium">
                          {formatAmount(record.amount, record.type === 'usdt' ? 4 : 2)}{' '}
                          {record.type.toUpperCase()}
                        </span>
                      </div>

                      <div className="flex justify-between">
                        <span className="text-muted-foreground">手续费</span>
                        <span className="text-red-600">
                          -{formatAmount(record.fee, record.type === 'usdt' ? 4 : 2)}{' '}
                          {record.type.toUpperCase()}
                        </span>
                      </div>

                      <div className="flex justify-between items-center pt-2 border-t">
                        <span className="text-muted-foreground">实际到账</span>
                        <span className="font-bold text-lg text-green-600">
                          {formatAmount(record.actualAmount, record.type === 'usdt' ? 4 : 2)}{' '}
                          {record.type.toUpperCase()}
                        </span>
                      </div>

                      {record.type === 'usdt' && record.address && (
                        <div className="pt-2 border-t">
                          <div className="text-muted-foreground mb-1">钱包地址</div>
                          <div className="text-xs font-mono break-all bg-secondary p-2 rounded">
                            {record.address}
                          </div>
                        </div>
                      )}

                      {record.type === 'cny' && record.bankName && (
                        <div className="pt-2 border-t space-y-1">
                          <div className="flex justify-between">
                            <span className="text-muted-foreground">银行</span>
                            <span>{record.bankName}</span>
                          </div>
                          <div className="flex justify-between">
                            <span className="text-muted-foreground">账号</span>
                            <span className="font-mono">{record.bankAccount}</span>
                          </div>
                          <div className="flex justify-between">
                            <span className="text-muted-foreground">户名</span>
                            <span>{record.accountName}</span>
                          </div>
                        </div>
                      )}

                      {record.status === 'approved' && record.txid && (
                        <div className="pt-2 border-t">
                          <div className="text-muted-foreground mb-1">交易哈希</div>
                          <a
                            href={`https://tronscan.org/#/transaction/${record.txid}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="text-xs font-mono text-primary hover:underline flex items-center gap-1"
                          >
                            {record.txid.slice(0, 10)}...{record.txid.slice(-8)}
                            <ArrowRight className="w-3 h-3" />
                          </a>
                        </div>
                      )}

                      {record.status === 'rejected' && record.rejectReason && (
                        <div className="pt-2 border-t">
                          <div className="text-muted-foreground mb-1">拒绝原因</div>
                          <div className="text-sm text-red-600">{record.rejectReason}</div>
                        </div>
                      )}

                      {record.reviewedAt && (
                        <div className="text-xs text-muted-foreground pt-2 border-t">
                          审核时间：{formatTime(record.reviewedAt)}
                        </div>
                      )}
                    </div>
                  </CardContent>
                </Card>
              ))
            ) : (
              <div className="text-center py-12 text-muted-foreground">
                <div className="text-4xl mb-2">📋</div>
                <div>暂无提现记录</div>
              </div>
            )}
          </TabsContent>
        </Tabs>
      </div>
    </div>
  );
}
