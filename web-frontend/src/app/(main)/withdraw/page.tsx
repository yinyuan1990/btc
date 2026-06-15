'use client';

import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useToast } from '@/components/ui/use-toast';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { ArrowDownCircle, Wallet, AlertCircle } from 'lucide-react';
import api from '@/lib/api';
import { useMutation, useQuery } from '@tanstack/react-query';
import { formatAmount } from '@/lib/utils';
import { useRouter } from 'next/navigation';

const usdtWithdrawSchema = z.object({
  amount: z.string()
    .min(1, '请输入金额')
    .refine((val) => !isNaN(Number(val)) && Number(val) >= 10, '最低提现金额为10 USDT'),
  address: z.string()
    .min(1, '请输入钱包地址')
    .regex(/^T[1-9A-HJ-NP-Za-km-z]{33}$/, '请输入有效的TRON钱包地址（T开头，34位）'),
});

const cnyWithdrawSchema = z.object({
  amount: z.string()
    .min(1, '请输入金额')
    .refine((val) => !isNaN(Number(val)) && Number(val) >= 100, '最低提现金额为100 CNY'),
  bankName: z.string().min(1, '请输入银行名称'),
  bankAccount: z.string().min(1, '请输入银行账号'),
  accountName: z.string().min(1, '请输入账户名'),
});

type UsdtWithdrawForm = z.infer<typeof usdtWithdrawSchema>;
type CnyWithdrawForm = z.infer<typeof cnyWithdrawSchema>;

export default function WithdrawPage() {
  const { toast } = useToast();
  const router = useRouter();
  const [activeTab, setActiveTab] = useState<'usdt' | 'cny'>('usdt');

  // 获取资产信息
  const { data: asset } = useQuery({
    queryKey: ['member-asset'],
    queryFn: async () => {
      const response = await api.get<{ data: any }>('/escrow/asset/balance');
      return response.data.data;
    },
  });

  const {
    register: registerUsdt,
    handleSubmit: handleSubmitUsdt,
    formState: { errors: errorsUsdt },
    reset: resetUsdt,
  } = useForm<UsdtWithdrawForm>({
    resolver: zodResolver(usdtWithdrawSchema),
  });

  const {
    register: registerCny,
    handleSubmit: handleSubmitCny,
    formState: { errors: errorsCny },
    reset: resetCny,
  } = useForm<CnyWithdrawForm>({
    resolver: zodResolver(cnyWithdrawSchema),
  });

  // USDT提现
  const withdrawUsdt = useMutation({
    mutationFn: async (data: UsdtWithdrawForm) => {
      return api.post('/escrow/withdraw/usdt', data);
    },
    onSuccess: () => {
      toast({
        title: '提现申请已提交',
        description: '请等待审核，预计1-3个工作日到账',
      });
      resetUsdt();
      router.push('/withdraw/history');
    },
    onError: (error: any) => {
      toast({
        title: '提现失败',
        description: error.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  // CNY提现
  const withdrawCny = useMutation({
    mutationFn: async (data: CnyWithdrawForm) => {
      return api.post('/escrow/withdraw/cny', data);
    },
    onSuccess: () => {
      toast({
        title: '提现申请已提交',
        description: '请等待审核，预计1-3个工作日到账',
      });
      resetCny();
      router.push('/withdraw/history');
    },
    onError: (error: any) => {
      toast({
        title: '提现失败',
        description: error.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  const onSubmitUsdt = (data: UsdtWithdrawForm) => {
    withdrawUsdt.mutate(data);
  };

  const onSubmitCny = (data: CnyWithdrawForm) => {
    withdrawCny.mutate(data);
  };

  return (
    <div>
      <Header title="提现" />

      <div className="p-4 space-y-4">
        {/* 资产概览 */}
        <Card className="bg-gradient-to-br from-blue-50 to-purple-50">
          <CardContent className="p-4">
            <div className="flex items-center gap-3 mb-3">
              <Wallet className="w-5 h-5 text-primary" />
              <span className="text-sm text-muted-foreground">可用余额</span>
            </div>
            <div className="grid grid-cols-2 gap-4">
              <div>
                <div className="text-xs text-muted-foreground mb-1">USDT</div>
                <div className="text-2xl font-bold">
                  {formatAmount(asset?.usdtAvailable || '0', 4)}
                </div>
              </div>
              <div>
                <div className="text-xs text-muted-foreground mb-1">CNY</div>
                <div className="text-2xl font-bold">
                  {formatAmount(asset?.cnyAvailable || '0', 2)}
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* 提现表单 */}
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <ArrowDownCircle className="w-5 h-5" />
              提现申请
            </CardTitle>
          </CardHeader>
          <CardContent>
            <Tabs value={activeTab} onValueChange={(v) => setActiveTab(v as 'usdt' | 'cny')}>
              <TabsList className="grid w-full grid-cols-2">
                <TabsTrigger value="usdt">USDT提现</TabsTrigger>
                <TabsTrigger value="cny">CNY提现</TabsTrigger>
              </TabsList>

              {/* USDT提现 */}
              <TabsContent value="usdt" className="space-y-4">
                <form onSubmit={handleSubmitUsdt(onSubmitUsdt)} className="space-y-4">
                  <div>
                    <Label htmlFor="usdtAmount">提现金额 (USDT)</Label>
                    <Input
                      id="usdtAmount"
                      type="text"
                      inputMode="decimal"
                      placeholder="最低10 USDT"
                      {...registerUsdt('amount')}
                    />
                    {errorsUsdt.amount && (
                      <p className="text-sm text-red-600 mt-1">{errorsUsdt.amount.message}</p>
                    )}
                    <p className="text-sm text-muted-foreground mt-1">
                      可用余额: {formatAmount(asset?.usdtAvailable || '0', 4)} USDT
                    </p>
                  </div>

                  <div>
                    <Label htmlFor="address">TRON钱包地址</Label>
                    <Input
                      id="address"
                      placeholder="T开头的34位TRON地址"
                      {...registerUsdt('address')}
                    />
                    {errorsUsdt.address && (
                      <p className="text-sm text-red-600 mt-1">{errorsUsdt.address.message}</p>
                    )}
                  </div>

                  <Alert>
                    <AlertCircle className="h-4 w-4" />
                    <AlertDescription className="text-sm">
                      <p className="font-semibold mb-1">提现说明：</p>
                      <ul className="list-disc list-inside space-y-1">
                        <li>最低提现金额：10 USDT</li>
                        <li>手续费：1 USDT/笔</li>
                        <li>到账时间：1-3个工作日</li>
                        <li>请确保钱包地址正确，错误地址无法找回</li>
                      </ul>
                    </AlertDescription>
                  </Alert>

                  <Button
                    type="submit"
                    className="w-full"
                    disabled={withdrawUsdt.isPending}
                  >
                    {withdrawUsdt.isPending ? '提交中...' : '提交申请'}
                  </Button>
                </form>
              </TabsContent>

              {/* CNY提现 */}
              <TabsContent value="cny" className="space-y-4">
                <form onSubmit={handleSubmitCny(onSubmitCny)} className="space-y-4">
                  <div>
                    <Label htmlFor="cnyAmount">提现金额 (CNY)</Label>
                    <Input
                      id="cnyAmount"
                      type="text"
                      inputMode="decimal"
                      placeholder="最低100 CNY"
                      {...registerCny('amount')}
                    />
                    {errorsCny.amount && (
                      <p className="text-sm text-red-600 mt-1">{errorsCny.amount.message}</p>
                    )}
                    <p className="text-sm text-muted-foreground mt-1">
                      可用余额: {formatAmount(asset?.cnyAvailable || '0', 2)} CNY
                    </p>
                  </div>

                  <div>
                    <Label htmlFor="bankName">银行名称</Label>
                    <Input
                      id="bankName"
                      placeholder="例如：中国工商银行"
                      {...registerCny('bankName')}
                    />
                    {errorsCny.bankName && (
                      <p className="text-sm text-red-600 mt-1">{errorsCny.bankName.message}</p>
                    )}
                  </div>

                  <div>
                    <Label htmlFor="bankAccount">银行账号</Label>
                    <Input
                      id="bankAccount"
                      placeholder="请输入银行账号"
                      {...registerCny('bankAccount')}
                    />
                    {errorsCny.bankAccount && (
                      <p className="text-sm text-red-600 mt-1">{errorsCny.bankAccount.message}</p>
                    )}
                  </div>

                  <div>
                    <Label htmlFor="accountName">账户名</Label>
                    <Input
                      id="accountName"
                      placeholder="请输入账户名"
                      {...registerCny('accountName')}
                    />
                    {errorsCny.accountName && (
                      <p className="text-sm text-red-600 mt-1">{errorsCny.accountName.message}</p>
                    )}
                  </div>

                  <Alert>
                    <AlertCircle className="h-4 w-4" />
                    <AlertDescription className="text-sm">
                      <p className="font-semibold mb-1">提现说明：</p>
                      <ul className="list-disc list-inside space-y-1">
                        <li>最低提现金额：100 CNY</li>
                        <li>手续费：2元/笔</li>
                        <li>到账时间：1-3个工作日</li>
                        <li>请确保银行信息正确</li>
                      </ul>
                    </AlertDescription>
                  </Alert>

                  <Button
                    type="submit"
                    className="w-full"
                    disabled={withdrawCny.isPending}
                  >
                    {withdrawCny.isPending ? '提交中...' : '提交申请'}
                  </Button>
                </form>
              </TabsContent>
            </Tabs>
          </CardContent>
        </Card>

        {/* 查看提现记录 */}
        <Button
          variant="outline"
          className="w-full"
          onClick={() => router.push('/withdraw/history')}
        >
          查看提现记录
        </Button>
      </div>
    </div>
  );
}
