'use client';

import { useRouter } from 'next/navigation';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import type { MerchantListing } from '@/types';
import { formatAmount } from '@/lib/utils';
import { User, TrendingUp, Wallet } from 'lucide-react';

interface ListingCardProps {
  listing: MerchantListing;
  tradeType?: 'buy' | 'sell';
}

export function ListingCard({ listing, tradeType }: ListingCardProps) {
  const router = useRouter();

  const handleTrade = () => {
    router.push(`/trade/${listing.id}`);
  };

  return (
    <Card className="p-4 hover:shadow-md transition-shadow cursor-pointer" onClick={handleTrade}>
      <div className="space-y-3">
        {/* 承兑商信息 */}
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2">
            <div className="h-10 w-10 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-semibold">
              {listing.merchant?.user?.username?.charAt(0) || 'M'}
            </div>
            <div>
              <div className="font-semibold flex items-center gap-2">
                {listing.merchant?.user?.username || '承兑商'}
                {listing.merchant?.totalTradeCount > 100 && (
                  <Badge variant="secondary" className="text-xs">
                    优质商家
                  </Badge>
                )}
              </div>
              <div className="text-xs text-gray-500 flex items-center gap-1">
                <TrendingUp className="h-3 w-3" />
                成交 {listing.merchant?.totalTradeCount || 0} 笔
              </div>
            </div>
          </div>
          
          <Badge variant={listing.type === 1 ? 'default' : 'secondary'}>
            {listing.type === 1 ? '买入' : '卖出'}
          </Badge>
        </div>

        {/* 价格和数量 */}
        <div className="grid grid-cols-3 gap-4 py-3 border-t border-b">
          <div>
            <div className="text-xs text-gray-500 mb-1">单价</div>
            <div className="font-semibold text-lg text-blue-600">
              ¥{formatAmount(listing.price)}
            </div>
          </div>
          <div>
            <div className="text-xs text-gray-500 mb-1">限额</div>
            <div className="text-sm">
              {formatAmount(listing.minAmount)} - {formatAmount(listing.maxAmount)}
            </div>
          </div>
          <div>
            <div className="text-xs text-gray-500 mb-1 flex items-center gap-1">
              <Wallet className="h-3 w-3" />
              可用
            </div>
            <div className="text-sm font-medium">
              {formatAmount(listing.availableAmount)} USDT
            </div>
          </div>
        </div>

        {/* 操作按钮 */}
        <Button 
          className="w-full" 
          variant={listing.type === 1 ? 'default' : 'secondary'}
          onClick={handleTrade}
        >
          {tradeType === 'buy' ? '购买 USDT' : '出售 USDT'}
        </Button>
      </div>
    </Card>
  );
}
