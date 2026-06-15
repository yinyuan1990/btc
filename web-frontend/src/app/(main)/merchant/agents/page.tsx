'use client';

import { useState } from 'react';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatAmount, formatTime } from '@/lib/utils';
import { Users, ChevronRight, ChevronLeft, TrendingUp, UserCheck, ArrowLeft } from 'lucide-react';

interface AgentStats {
  direct_count: number;
  level2_count: number;
  total_count: number;
  direct_merchant_count: number;
  total_volume: number;
  invite_code: string;
}

interface ReferralItem {
  user_id: number;
  username: string;
  phone: string | null;
  is_merchant: boolean;
  sub_count: number;
  order_count: number;
  total_volume: number;
  created_at: string | null;
}

export default function MerchantAgentsPage() {
  const [breadcrumb, setBreadcrumb] = useState<{ id: number; name: string }[]>([]);
  const [page, setPage] = useState(1);

  const currentParentId = breadcrumb.length > 0
    ? breadcrumb[breadcrumb.length - 1].id
    : undefined;

  const { data: stats } = useQuery({
    queryKey: ['agent-stats'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/agents/stats');
      return (res as any).data as AgentStats;
    },
  });

  const { data: referrals, isLoading } = useQuery({
    queryKey: ['agent-referrals', currentParentId, page],
    queryFn: async () => {
      const params: any = { page, per_page: 20 };
      if (currentParentId) params.parent_id = currentParentId;
      const res = await api.get('/escrow/merchant/agents/referrals', { params });
      return (res as any).data as {
        list: ReferralItem[];
        total: number;
        page: number;
        per_page: number;
      };
    },
  });

  const drillDown = (item: ReferralItem) => {
    setBreadcrumb((prev) => [...prev, { id: item.user_id, name: item.username }]);
    setPage(1);
  };

  const goBack = () => {
    setBreadcrumb((prev) => prev.slice(0, -1));
    setPage(1);
  };

  const goToLevel = (index: number) => {
    setBreadcrumb((prev) => prev.slice(0, index));
    setPage(1);
  };

  return (
    <div>
      <Header title="代理管理" />

      <div className="p-4 space-y-4">
        {/* Stats */}
        <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
          <Card>
            <CardContent className="p-4 text-center">
              <div className="text-2xl font-bold text-primary">{stats?.direct_count ?? 0}</div>
              <div className="text-xs text-muted-foreground mt-1">直推人数</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 text-center">
              <div className="text-2xl font-bold text-blue-600">{stats?.total_count ?? 0}</div>
              <div className="text-xs text-muted-foreground mt-1">团队总人数</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 text-center">
              <div className="text-2xl font-bold text-green-600">{stats?.direct_merchant_count ?? 0}</div>
              <div className="text-xs text-muted-foreground mt-1">承兑商数</div>
            </CardContent>
          </Card>
          <Card>
            <CardContent className="p-4 text-center">
              <div className="text-2xl font-bold text-orange-600">
                {formatAmount(String(stats?.total_volume ?? 0), 2)}
              </div>
              <div className="text-xs text-muted-foreground mt-1">团队总交易(U)</div>
            </CardContent>
          </Card>
        </div>

        {/* Breadcrumb */}
        <Card>
          <CardHeader className="pb-2">
            <div className="flex items-center gap-2 flex-wrap">
              <button
                onClick={() => goToLevel(0)}
                className={`text-sm font-medium ${breadcrumb.length === 0 ? 'text-primary' : 'text-muted-foreground hover:text-primary cursor-pointer'}`}
              >
                我的下级
              </button>
              {breadcrumb.map((b, i) => (
                <span key={b.id} className="flex items-center gap-1">
                  <ChevronRight className="w-4 h-4 text-muted-foreground" />
                  <button
                    onClick={() => goToLevel(i + 1)}
                    className={`text-sm font-medium ${i === breadcrumb.length - 1 ? 'text-primary' : 'text-muted-foreground hover:text-primary cursor-pointer'}`}
                  >
                    {b.name}
                  </button>
                </span>
              ))}
              {breadcrumb.length > 0 && (
                <Button variant="ghost" size="sm" className="ml-auto" onClick={goBack}>
                  <ArrowLeft className="w-4 h-4 mr-1" />
                  返回上级
                </Button>
              )}
            </div>
          </CardHeader>
          <CardContent className="pt-0">
            {isLoading ? (
              <div className="text-center py-8 text-muted-foreground">加载中...</div>
            ) : referrals?.list && referrals.list.length > 0 ? (
              <div className="space-y-3">
                {referrals.list.map((item) => (
                  <div
                    key={item.user_id}
                    className="border rounded-lg p-4"
                  >
                    <div className="flex justify-between items-start">
                      <div className="flex-1">
                        <div className="flex items-center gap-2 mb-1">
                          <span className="font-medium">{item.username}</span>
                          {item.is_merchant && (
                            <Badge variant="default" className="text-xs">承兑商</Badge>
                          )}
                        </div>
                        {item.phone && (
                          <div className="text-xs text-muted-foreground">{item.phone}</div>
                        )}
                        <div className="text-xs text-muted-foreground mt-1">
                          注册时间: {item.created_at ?? '-'}
                        </div>
                      </div>
                      <div className="text-right space-y-1">
                        <div className="flex items-center gap-1 text-sm">
                          <TrendingUp className="w-3.5 h-3.5 text-green-600" />
                          <span className="font-medium">{formatAmount(String(item.total_volume), 2)}U</span>
                        </div>
                        <div className="text-xs text-muted-foreground">
                          {item.order_count}笔订单
                        </div>
                      </div>
                    </div>

                    <div className="flex justify-between items-center mt-3 pt-3 border-t">
                      <div className="flex items-center gap-1 text-sm text-muted-foreground">
                        <Users className="w-3.5 h-3.5" />
                        <span>下级 {item.sub_count} 人</span>
                      </div>
                      {item.sub_count > 0 && (
                        <Button
                          variant="outline"
                          size="sm"
                          onClick={() => drillDown(item)}
                        >
                          查看下级
                          <ChevronRight className="w-4 h-4 ml-1" />
                        </Button>
                      )}
                    </div>
                  </div>
                ))}

                {/* Pagination */}
                {referrals.total > referrals.per_page && (
                  <div className="flex justify-center items-center gap-4 pt-4">
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={page <= 1}
                      onClick={() => setPage((p) => p - 1)}
                    >
                      <ChevronLeft className="w-4 h-4" />
                      上一页
                    </Button>
                    <span className="text-sm text-muted-foreground">
                      {page} / {Math.ceil(referrals.total / referrals.per_page)}
                    </span>
                    <Button
                      variant="outline"
                      size="sm"
                      disabled={page >= Math.ceil(referrals.total / referrals.per_page)}
                      onClick={() => setPage((p) => p + 1)}
                    >
                      下一页
                      <ChevronRight className="w-4 h-4" />
                    </Button>
                  </div>
                )}
              </div>
            ) : (
              <div className="text-center py-12">
                <Users className="w-12 h-12 mx-auto text-muted-foreground/30 mb-2" />
                <div className="text-muted-foreground">暂无下级用户</div>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
