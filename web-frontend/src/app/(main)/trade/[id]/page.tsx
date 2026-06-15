'use client';

import { useState } from 'react';
import { useRouter, useParams } from 'next/navigation';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { Badge } from '@/components/ui/badge';
import { useToast } from '@/components/ui/use-toast';
import { useListing, useCreateOrder } from '@/hooks';
import { formatAmount } from '@/lib/utils';
import { ArrowLeft, User, TrendingUp, AlertCircle } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';

const tradeSchema = z.object({
  usdtAmount: z.string()
    .min(1, '请输入交易数量')
    .refine((val) => !isNaN(Number(val)) && Number(val) > 0, '请输入有效的数量'),
});

type TradeForm = z.infer<typeof tradeSchema>;

export default function TradePage() {
  const router = useRouter();
  const params = useParams();
  const { toast } = useToast();
  const listingId = Number(params.id);

  const { data: listing, isLoading } = useListing(listingId);
  const createOrder = useCreateOrder();

  const {
    register,
    handleSubmit,
    watch,
    setValue,
    formState: { errors },
  } = useForm<TradeForm>({
    resolver: zodResolver(tradeSchema),
  });

  const usdtAmount = watch('usdtAmount');
  const cnyAmount = usdtAmount && listing 
    ? (Number(usdtAmount) * Number(listing.price)).toFixed(2)
    : '0.00';

  // 快捷金额按钮
  const quickAmounts = listing ? [
    Number(listing.minAmount),
    Math.floor((Number(listing.minAmount) + Number(listing.maxAmount)) / 2),
    Number(listing.maxAmount),
  ] : [];

  const handleQuickAmount = (amount: number) => {
    setValue('usdtAmount', amount.toString());
  };

  const onSubmit = async (data: TradeForm) => {
    if (!listing) return;

    const amount = Number(data.usdtAmount);
    const min = Number(listing.minAmount);
    const max = Number(listing.maxAmount);
    const available = Number(listing.availableAmount);

    // 验证金额范围
    if (amount < min || amount > max) {
      toast({
        title: '金额超出限制',
        description: `交易金额必须在 ${min} - ${max} USDT 之间`,
        variant: 'destructive',
      });
      return;
    }

    if (amount > available) {
      toast({
        title: '可用余额不足',
        description: '承兑商可用余额不足，请减少交易数量',
        variant: 'destructive',
      });
      return;
    }

    try {
      const result = await createOrder.mutateAsync({
        listingId: listing.id,
        usdtAmount: data.usdtAmount,
      });

      toast({
        title: '订单创建成功',
        description: '正在跳转到订单详情页...',
      });

      // 跳转到订单详情页
      if (result.id) {
        router.push(`/order/${result.id}`);
      }
    } catch (error) {
      toast({
        title: '创建订单失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  if (isLoading) {
    return (
      <div className="container mx-auto px-4 py-6 max-w-2xl">
        <Skeleton className="h-8 w-32 mb-6" />
        <Card className="p-6">
          <div className="space-y-4">
            <Skeleton className="h-20 w-full" />
            <Skeleton className="h-32 w-full" />
            <Skeleton className="h-12 w-full" />
          </div>
        </Card>
      </div>
    );
  }

  if (!listing) {
    return (
      <div className="container mx-auto px-4 py-6 max-w-2xl">
        <Alert variant="destructive">
          <AlertCircle className="h-4 w-4" />
          <AlertDescription>
            挂单不存在或已下架
          </AlertDescription>
        </Alert>
        <Button onClick={() => router.back()} className="mt-4">
          返回
        </Button>
      </div>
    );
  }

  return (
    <div className="container mx-auto px-4 py-6 max-w-2xl">
      {/* 返回按钮 */}
      <Button
        variant="ghost"
        onClick={() => router.back()}
        className="mb-4"
      >
        <ArrowLeft className="h-4 w-4 mr-2" />
        返回
      </Button>

      <Card className="p-6">
        {/* 承兑商信息 */}
        <div className="flex items-center justify-between mb-6 pb-6 border-b">
          <div className="flex items-center gap-3">
            <div className="h-12 w-12 rounded-full bg-gradient-to-br from-blue-500 to-indigo-600 flex items-center justify-center text-white font-semibold text-lg">
              {listing.merchant?.user?.username?.charAt(0) || 'M'}
            </div>
            <div>
              <div className="font-semibold text-lg flex items-center gap-2">
                {listing.merchant?.user?.username || '承兑商'}
                {listing.merchant?.totalTradeCount > 100 && (
                  <Badge variant="secondary" className="text-xs">
                    优质商家
                  </Badge>
                )}
              </div>
              <div className="text-sm text-gray-500 flex items-center gap-1">
                <TrendingUp className="h-3 w-3" />
                成交 {listing.merchant?.totalTradeCount || 0} 笔
              </div>
            </div>
          </div>
          <Badge variant={listing.type === 1 ? 'default' : 'secondary'} className="text-sm px-3 py-1">
            {listing.type === 1 ? '买入' : '卖出'}
          </Badge>
        </div>

        {/* 价格信息 */}
        <div className="grid grid-cols-3 gap-4 mb-6 p-4 bg-gray-50 rounded-lg">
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
            <div className="text-xs text-gray-500 mb-1">可用</div>
            <div className="text-sm font-medium">
              {formatAmount(listing.availableAmount)} USDT
            </div>
          </div>
        </div>

        {/* 交易表单 */}
        <form onSubmit={handleSubmit(onSubmit)} className="space-y-6">
          {/* USDT 数量 */}
          <div>
            <Label htmlFor="usdtAmount">交易数量 (USDT)</Label>
            <Input
              id="usdtAmount"
              type="text"
              inputMode="decimal"
              placeholder={`${listing.minAmount} - ${listing.maxAmount}`}
              {...register('usdtAmount')}
              className="mt-1 text-lg"
            />
            {errors.usdtAmount && (
              <p className="mt-1 text-sm text-red-600">{errors.usdtAmount.message}</p>
            )}

            {/* 快捷金额 */}
            <div className="flex gap-2 mt-2">
              {quickAmounts.map((amount) => (
                <Button
                  key={amount}
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => handleQuickAmount(amount)}
                >
                  {formatAmount(amount)}
                </Button>
              ))}
            </div>
          </div>

          {/* 支付金额 */}
          <div className="p-4 bg-blue-50 rounded-lg">
            <div className="flex items-center justify-between">
              <span className="text-gray-600">需支付</span>
              <div className="text-right">
                <div className="text-2xl font-bold text-blue-600">
                  ¥{cnyAmount}
                </div>
                <div className="text-xs text-gray-500">
                  {usdtAmount || '0'} USDT × ¥{listing.price}
                </div>
              </div>
            </div>
          </div>

          {/* 提示信息 */}
          <Alert>
            <AlertCircle className="h-4 w-4" />
            <AlertDescription className="text-sm">
              {listing.type === 1 ? (
                <>
                  1. 点击确认后将创建订单<br />
                  2. 请在30分钟内完成付款<br />
                  3. 付款后点击"已付款"等待承兑商释放USDT
                </>
              ) : (
                <>
                  1. 点击确认后将创建订单并锁定您的USDT<br />
                  2. 等待承兑商付款<br />
                  3. 确认收款后释放USDT
                </>
              )}
            </AlertDescription>
          </Alert>

          {/* 提交按钮 */}
          <Button
            type="submit"
            className="w-full"
            size="lg"
            disabled={createOrder.isPending || !usdtAmount}
          >
            {createOrder.isPending ? '创建中...' : `确认${listing.type === 1 ? '买入' : '卖出'}`}
          </Button>
        </form>
      </Card>
    </div>
  );
}
