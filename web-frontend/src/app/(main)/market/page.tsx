'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatAmount } from '@/lib/utils';
import { TrendingUp, TrendingDown, ArrowRight } from 'lucide-react';

interface Listing {
  id: number;
  merchant_id: number;
  merchant_name: string;
  order_type: number;
  usdt_amount: string;
  min_amount: string;
  max_amount: string;
  price: string;
  status: number;
}

export default function MarketPage() {
  const router = useRouter();
  const [activeTab, setActiveTab] = useState<'buy' | 'sell'>('buy');

  // 获取汇率
  const { data: rateData } = useQuery({
    queryKey: ['exchange-rate'],
    queryFn: async () => {
      const response = await api.get<{ data: any }>('/escrow/rate/okx');
      return response.data.data;
    },
    refetchInterval: 60000, // 每分钟刷新
  });

  // 获取卖单列表（会员买入）
  const { data: sellListings, isLoading: sellLoading } = useQuery({
    queryKey: ['sell-listings'],
    queryFn: async () => {
      const response = await api.get<{ data: { list: Listing[] } }>('/escrow/listing/list', {
        params: { order_type: 2 }, // 2=卖单
      });
      return response.data.data.list;
    },
  });

  // 获取买单列表（会员卖出）
  const { data: buyListings, isLoading: buyLoading } = useQuery({
    queryKey: ['buy-listings'],
    queryFn: async () => {
      const response = await api.get<{ data: { list: Listing[] } }>('/escrow/listing/list', {
        params: { order_type: 1 }, // 1=买单
      });
      return response.data.data.list;
    },
  });

  const handleTrade = (listing: Listing) => {
    router.push(`/trade/${listing.id}`);
  };

  const listings = activeTab === 'buy' ? sellListings : buyListings;
  const isLoading = activeTab === 'buy' ? sellLoading : buyLoading;

  return (
    <div className="space-y-4 p-4">
      {/* 实时行情 */}
      <Card className="bg-gradient-to-br from-blue-50 to-purple-50">
        <CardHeader className="pb-3">
          <CardTitle className="text-lg flex items-center gap-2">
            <TrendingUp className="w-5 h-5 text-green-600" />
            实时行情
          </CardTitle>
        </CardHeader>
        <CardContent>
          <div className="grid grid-cols-2 gap-4">
            <div>
              <div className="text-sm text-muted-foreground mb-1">当前汇率</div>
              <div className="text-2xl font-bold text-green-600">
                ¥{formatAmount(rateData?.final_rate || '0', 4)}
              </div>
              <div className="text-xs text-muted-foreground mt-1">
                基准: ¥{formatAmount(rateData?.base_rate || '0', 4)}
              </div>
            </div>
            <div>
              <div className="text-sm text-muted-foreground mb-1">浮动比例</div>
              <div className="text-xl font-semibold text-orange-600">
                +{((rateData?.float_rate || 0) * 100).toFixed(2)}%
              </div>
              <div className="text-xs text-muted-foreground mt-1">
                更新时间: {new Date().toLocaleTimeString('zh-CN')}
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* 交易类型切换 */}
      <Tabs value={activeTab} onValueChange={(v) => setActiveTab(v as 'buy' | 'sell')}>
        <TabsList className="grid w-full grid-cols-2">
          <TabsTrigger value="buy" className="data-[state=active]:bg-green-500 data-[state=active]:text-white">
            <TrendingUp className="w-4 h-4 mr-2" />
            我要买入
          </TabsTrigger>
          <TabsTrigger value="sell" className="data-[state=active]:bg-red-500 data-[state=active]:text-white">
            <TrendingDown className="w-4 h-4 mr-2" />
            我要卖出
          </TabsTrigger>
        </TabsList>

        <TabsContent value="buy" className="space-y-3 mt-4">
          {isLoading ? (
            <div className="text-center py-12 text-muted-foreground">加载中...</div>
          ) : listings && listings.length > 0 ? (
            listings.map((listing) => (
              <Card key={listing.id} className="hover:shadow-md transition-shadow">
                <CardContent className="p-4">
                  <div className="flex justify-between items-start mb-3">
                    <div>
                      <div className="font-semibold text-lg">{listing.merchant_name}</div>
                      <div className="text-sm text-muted-foreground">
                        承兑商 #{listing.merchant_id}
                      </div>
                    </div>
                    <Badge variant="secondary">在线</Badge>
                  </div>

                  <div className="grid grid-cols-2 gap-3 mb-3">
                    <div>
                      <div className="text-xs text-muted-foreground mb-1">单价</div>
                      <div className="text-lg font-bold text-green-600">
                        ¥{formatAmount(listing.price, 4)}
                      </div>
                    </div>
                    <div>
                      <div className="text-xs text-muted-foreground mb-1">可用数量</div>
                      <div className="text-lg font-semibold">
                        {formatAmount(listing.usdt_amount, 4)} USDT
                      </div>
                    </div>
                  </div>

                  <div className="flex justify-between items-center text-sm text-muted-foreground mb-3">
                    <span>限额: ¥{formatAmount(listing.min_amount, 2)} - ¥{formatAmount(listing.max_amount, 2)}</span>
                  </div>

                  <Button
                    className="w-full bg-green-600 hover:bg-green-700"
                    onClick={() => handleTrade(listing)}
                  >
                    立即买入
                    <ArrowRight className="w-4 h-4 ml-2" />
                  </Button>
                </CardContent>
              </Card>
            ))
          ) : (
            <div className="text-center py-12">
              <div className="text-4xl mb-2">📋</div>
              <div className="text-muted-foreground">暂无卖单</div>
            </div>
          )}
        </TabsContent>

        <TabsContent value="sell" className="space-y-3 mt-4">
          {isLoading ? (
            <div className="text-center py-12 text-muted-foreground">加载中...</div>
          ) : listings && listings.length > 0 ? (
            listings.map((listing) => (
              <Card key={listing.id} className="hover:shadow-md transition-shadow">
                <CardContent className="p-4">
                  <div className="flex justify-between items-start mb-3">
                    <div>
                      <div className="font-semibold text-lg">{listing.merchant_name}</div>
                      <div className="text-sm text-muted-foreground">
                        承兑商 #{listing.merchant_id}
                      </div>
                    </div>
                    <Badge variant="secondary">在线</Badge>
                  </div>

                  <div className="grid grid-cols-2 gap-3 mb-3">
                    <div>
                      <div className="text-xs text-muted-foreground mb-1">单价</div>
                      <div className="text-lg font-bold text-red-600">
                        ¥{formatAmount(listing.price, 4)}
                      </div>
                    </div>
                    <div>
                      <div className="text-xs text-muted-foreground mb-1">需求数量</div>
                      <div className="text-lg font-semibold">
                        {formatAmount(listing.usdt_amount, 4)} USDT
                      </div>
                    </div>
                  </div>

                  <div className="flex justify-between items-center text-sm text-muted-foreground mb-3">
                    <span>限额: ¥{formatAmount(listing.min_amount, 2)} - ¥{formatAmount(listing.max_amount, 2)}</span>
                  </div>

                  <Button
                    className="w-full bg-red-600 hover:bg-red-700"
                    onClick={() => handleTrade(listing)}
                  >
                    立即卖出
                    <ArrowRight className="w-4 h-4 ml-2" />
                  </Button>
                </CardContent>
              </Card>
            ))
          ) : (
            <div className="text-center py-12">
              <div className="text-4xl mb-2">📋</div>
              <div className="text-muted-foreground">暂无买单</div>
            </div>
          )}
        </TabsContent>
      </Tabs>
    </div>
  );
}
