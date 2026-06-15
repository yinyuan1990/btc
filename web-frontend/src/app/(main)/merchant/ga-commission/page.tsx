'use client';

import { useState } from 'react';
import { Header } from '@/components/layout';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatTime, formatAmount } from '@/lib/utils';
import { ArrowUpCircle, ArrowDownCircle, ChevronLeft, ChevronRight, Award } from 'lucide-react';

interface CommissionLog {
  id: number;
  order_no: string | null;
  amount: string;
  type: 'earn' | 'pay';
  remark: string;
  created_at: string;
}

interface CommissionData {
  summary: {
    total_earned: string;
    total_paid: string;
    unpaid: string;
  } | null;
  list: CommissionLog[];
  total: number;
  page: number;
  per_page: number;
}

export default function GaCommissionPage() {
  const [page, setPage] = useState(1);

  const { data, isLoading } = useQuery({
    queryKey: ['ga-commission-logs', page],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/ga-commission/logs', {
        params: { page, per_page: 10 },
      });
      return (res as any).data as CommissionData;
    },
  });

  const summary = data?.summary;
  const totalPages = data ? Math.ceil(data.total / data.per_page) : 0;

  return (
    <div>
      <Header title="总代理佣金" />
      <div className="p-4 space-y-4">
        {/* 佣金概览 */}
        <Card className="border-amber-200 bg-gradient-to-r from-amber-50 to-orange-50">
          <CardContent className="p-4">
            <div className="flex items-center gap-2 mb-3">
              <Award className="w-5 h-5 text-amber-500" />
              <span className="font-semibold text-amber-700">佣金概览</span>
            </div>
            <div className="grid grid-cols-3 gap-3">
              <div className="text-center">
                <p className="text-xs text-gray-500 mb-1">累计佣金</p>
                <p className="text-lg font-bold text-amber-600">
                  {summary ? formatAmount(summary.total_earned, 4) : '0.0000'}
                </p>
                <p className="text-xs text-gray-400">USDT</p>
              </div>
              <div className="text-center">
                <p className="text-xs text-gray-500 mb-1">已发放</p>
                <p className="text-lg font-bold text-green-600">
                  {summary ? formatAmount(summary.total_paid, 4) : '0.0000'}
                </p>
                <p className="text-xs text-gray-400">USDT</p>
              </div>
              <div className="text-center">
                <p className="text-xs text-gray-500 mb-1">待发放</p>
                <p className="text-lg font-bold text-red-500">
                  {summary ? formatAmount(summary.unpaid, 4) : '0.0000'}
                </p>
                <p className="text-xs text-gray-400">USDT</p>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* 佣金明细 */}
        <div className="space-y-3">
          <h3 className="font-medium text-sm text-gray-600">佣金明细</h3>

          {isLoading ? (
            <div className="text-center py-8 text-muted-foreground">加载中...</div>
          ) : !data?.list?.length ? (
            <div className="text-center py-12">
              <div className="text-4xl mb-2">💰</div>
              <div className="text-muted-foreground">暂无佣金记录</div>
            </div>
          ) : (
            <>
              {data.list.map((log) => {
                const isEarn = log.type === 'earn';
                return (
                  <Card key={log.id}>
                    <CardContent className="p-4">
                      <div className="flex justify-between items-start mb-2">
                        <div className="flex items-center gap-2">
                          {isEarn ? (
                            <ArrowUpCircle className="w-5 h-5 text-amber-500 flex-shrink-0" />
                          ) : (
                            <ArrowDownCircle className="w-5 h-5 text-green-600 flex-shrink-0" />
                          )}
                          <div>
                            <div className="font-medium">
                              {isEarn ? '佣金产生' : '佣金发放'}
                            </div>
                            <div className="text-xs text-muted-foreground">
                              {formatTime(log.created_at)}
                            </div>
                          </div>
                        </div>
                        <Badge variant={isEarn ? 'default' : 'secondary'}>
                          {isEarn ? '产生' : '发放'}
                        </Badge>
                      </div>

                      <div className="flex justify-between items-center">
                        <div>
                          <div className="text-xs text-muted-foreground mb-1">金额</div>
                          <div className={`text-lg font-bold ${isEarn ? 'text-amber-600' : 'text-green-600'}`}>
                            {isEarn ? '+' : '-'}{formatAmount(log.amount, 6)} USDT
                          </div>
                        </div>
                        {log.order_no && (
                          <div className="text-right">
                            <div className="text-xs text-muted-foreground mb-1">订单号</div>
                            <div className="text-xs font-mono">{log.order_no}</div>
                          </div>
                        )}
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
          )}
        </div>
      </div>
    </div>
  );
}
