'use client';

import { useState, useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { Alert, AlertDescription } from '@/components/ui/alert';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { useQuery } from '@tanstack/react-query';
import { useMerchantListings, useCreateListing, useUpdateListing, useDeleteListing, useMerchantGlobalSwitch, useToggleMerchantGlobalSwitch, useMerchantInfo } from '@/hooks/api/merchant';
import { formatAmount } from '@/lib/utils';
import { Plus, Edit, Trash2 } from 'lucide-react';
import api from '@/lib/api';

const MIN_USDT = 10;
const MAX_USDT = 50000;

const listingSchema = z.object({
  type: z.enum(['1', '2']),
  paymentMethods: z.array(z.enum(['alipay', 'bank', 'wechat'])).min(1, '请选择至少一种收款方式'),
  price: z.string().min(1, '请输入价格').refine((val) => {
    const num = parseFloat(val);
    return !isNaN(num) && num > 0;
  }, '请输入有效的价格'),
  minAmount: z.string().refine((val) => {
    const num = parseFloat(val);
    return !isNaN(num) && num >= MIN_USDT;
  }, `最小金额不能低于 ${MIN_USDT} USDT`),
  maxAmount: z.string().refine((val) => {
    const num = parseFloat(val);
    return !isNaN(num) && num >= MIN_USDT && num <= MAX_USDT;
  }, `最大金额范围 ${MIN_USDT} - ${MAX_USDT} USDT`),
}).refine((data) => {
  const min = parseFloat(data.minAmount);
  const max = parseFloat(data.maxAmount);
  return !isNaN(min) && !isNaN(max) && max >= min;
}, { message: '最大金额不能小于最小金额', path: ['maxAmount'] });

type ListingForm = z.infer<typeof listingSchema>;

export default function MerchantListingPage() {
  const router = useRouter();
  const { toast } = useToast();
  const { data: listingsData, isLoading } = useMerchantListings();
  const listings = listingsData || [];
  const { data: merchantInfo } = useMerchantInfo();
  const depositBalance = merchantInfo?.depositAmount || '0';

  const { data: globalSwitch } = useMerchantGlobalSwitch();
  const toggleGlobalSwitch = useToggleMerchantGlobalSwitch();
  const createListing = useCreateListing();
  const updateListing = useUpdateListing();
  const deleteListing = useDeleteListing();

  const [showDialog, setShowDialog] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [showSwitchConfirm, setShowSwitchConfirm] = useState(false);
  const [pendingDeleteId, setPendingDeleteId] = useState<number | null>(null);
  const [payMethodWarning, setPayMethodWarning] = useState<string | null>(null);

  const {
    register,
    handleSubmit,
    reset,
    setValue,
    watch,
    formState: { errors },
  } = useForm<ListingForm>({
    resolver: zodResolver(listingSchema),
    defaultValues: {
      type: '1',
      paymentMethods: ['bank'],
    },
  });

  const typeValue = watch('type');
  const paymentMethodsValue = watch('paymentMethods') || [];
  const isSwitchOn = (globalSwitch?.status ?? 1) === 1;

  const { data: enabledPayments } = useQuery({
    queryKey: ['my-payments'],
    queryFn: async () => {
      const res: any = await api.get('/escrow/user-payment/my-list');
      return res.data as { id: number; payType: string; status: number }[];
    },
  });
  const payTypeMap: Record<string, string> = { bank_card: 'bank', alipay: 'alipay', wechat: 'wechat' };
  const payLabelMap: Record<string, string> = { bank: '银行卡', alipay: '支付宝', wechat: '微信支付' };
  const enabledMethods = (enabledPayments || [])
    .filter((p) => p.status === 1)
    .map((p) => payTypeMap[p.payType] || p.payType)
    .filter((v, i, a) => a.indexOf(v) === i);

  const { data: rateData } = useQuery({
    queryKey: ['okx-rate'],
    queryFn: async () => {
      const res: any = await api.get('/escrow/rate/current');
      return res.data;
    },
    refetchInterval: 60000,
  });

  useEffect(() => {
    if (!rateData || !showDialog) return;
    if (rateData.baseRate) setValue('price', Number(rateData.baseRate).toFixed(4));
  }, [rateData, showDialog, setValue]);

  const handleCreate = () => {
    setEditingId(null);
    const price = rateData?.baseRate ? Number(rateData.baseRate).toFixed(4) : '';
    reset({
      type: '1',
      paymentMethods: enabledMethods.length > 0 ? [enabledMethods[0]] : [],
      price,
      minAmount: '',
      maxAmount: '',
    });
    setShowDialog(true);
  };

  const handleEdit = (listing: any) => {
    setEditingId(listing.id);
    const methods = (listing.paymentMethod || 'bank').split(',').filter(Boolean);
    reset({
      type: listing.type.toString(),
      paymentMethods: methods as any,
      price: listing.price,
      minAmount: listing.minAmount,
      maxAmount: listing.maxAmount,
    });
    setShowDialog(true);
  };

  const onSubmit = async (data: ListingForm) => {
    try {
      const paymentMethodStr = data.paymentMethods.join(',');
      if (editingId) {
        await updateListing.mutateAsync({
          id: editingId,
          payment_method: paymentMethodStr,
          price: data.price,
          min_amount: data.minAmount,
          max_amount: data.maxAmount,
        });
        toast({
          title: '更新成功',
          description: '挂单已更新',
        });
      } else {
        const payload = {
          type: Number(data.type) as 1 | 2,
          payment_method: paymentMethodStr,
          price: data.price,
          min_amount: data.minAmount,
          max_amount: data.maxAmount,
        };
        await createListing.mutateAsync(payload);
        toast({
          title: '创建成功',
          description: '挂单已创建',
        });
      }
      setShowDialog(false);
    } catch (error: any) {
      let msg = '请稍后重试';
      if (error?.response?.data?.errors) {
        const errs = error.response.data.errors;
        msg = Object.values(errs).flat().join('；');
      } else if (error?.response?.data?.message) {
        msg = error.response.data.message;
      } else if (error instanceof Error) {
        msg = error.message;
      }
      if (msg.includes('收款方式未启用')) {
        setShowDialog(false);
        setPayMethodWarning(msg);
      } else {
        toast({
          title: '操作失败',
          description: msg,
          variant: 'destructive',
        });
      }
    }
  };

  const handleToggleStatus = async (id: number, currentStatus: number) => {
    try {
      await updateListing.mutateAsync({
        id,
        status: currentStatus === 1 ? 0 : 1,
      });
      toast({
        title: '操作成功',
        description: currentStatus === 1 ? '挂单已停用' : '挂单已启用',
      });
    } catch (error) {
      toast({
        title: '操作失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  const confirmDeleteListing = async () => {
    if (pendingDeleteId == null) return;
    const id = pendingDeleteId;
    try {
      await deleteListing.mutateAsync(id);
      setPendingDeleteId(null);
      toast({
        title: '删除成功',
        description: '挂单已删除',
      });
    } catch (error) {
      toast({
        title: '删除失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  return (
    <div className="container mx-auto px-4 py-6 max-w-6xl">
      <div className="mb-4">
        <Alert className={isSwitchOn ? '' : 'border-red-200 bg-red-50'}>
          <AlertDescription className="flex items-center justify-between gap-3">
            <div>
              <div className="font-medium">承兑商全局开关</div>
              <div className="text-sm text-muted-foreground">
                关闭后将停止所有挂单展示与接单（当前启用挂单会被自动停用）。
              </div>
            </div>
            <Button
              variant={isSwitchOn ? 'outline' : 'destructive'}
              disabled={toggleGlobalSwitch.isPending}
              onClick={() => {
                if (isSwitchOn) setShowSwitchConfirm(true);
                else toggleGlobalSwitch.mutate(1);
              }}
            >
              {isSwitchOn ? '关闭' : '开启'}
            </Button>
          </AlertDescription>
        </Alert>
      </div>

      <div className="flex items-center justify-between mb-6">
        <h1 className="text-2xl font-bold">挂单管理</h1>
        <Button onClick={handleCreate}>
          <Plus className="h-4 w-4 mr-2" />
          创建挂单
        </Button>
      </div>

      {/* 挂单列表 */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        {isLoading ? (
          <>
            {[1, 2].map((i) => (
              <Card key={i} className="p-6">
                <Skeleton className="h-32 w-full" />
              </Card>
            ))}
          </>
        ) : listings && listings.length > 0 ? (
          listings.map((listing) => (
            <Card key={listing.id} className={`p-6 transition-all ${listing.status !== 1 ? 'opacity-60' : ''}`}>
              <div className="flex items-center justify-between mb-4">
                <span className={`inline-flex items-center justify-center rounded-lg px-5 py-2 text-base font-bold tracking-wide text-white ${listing.type === 1 ? 'bg-green-500' : 'bg-red-500'}`}>
                  {listing.type === 1 ? '买 入' : '卖 出'}
                </span>
                <button
                  type="button"
                  onClick={() => handleToggleStatus(listing.id, listing.status)}
                  className={`relative inline-flex h-7 w-[52px] shrink-0 cursor-pointer items-center rounded-full transition-colors duration-200 focus-visible:outline-none ${listing.status === 1 ? 'bg-green-500' : 'bg-gray-300'}`}
                >
                  <span className={`pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow-md transition-transform duration-200 ${listing.status === 1 ? 'translate-x-7' : 'translate-x-1'}`} />
                </button>
              </div>

              <div className="space-y-3">
                <div className="flex justify-between">
                  <span className="text-white">汇率</span>
                  <span className="font-semibold text-lg text-white">¥{formatAmount(listing.price)}</span>
                </div>
                <div className="flex justify-between">
                  <span className="text-white">支付方式</span>
                  <span className="font-medium text-white">
                    {(listing.paymentMethod || '').split(',').map((m: string) => {
                      const names: Record<string, string> = { bank: '银行卡', alipay: '支付宝', wechat: '微信' };
                      return names[m.trim()] || m;
                    }).filter(Boolean).join(' / ') || '未设置'}
                  </span>
                </div>
                <div className="flex justify-between">
                  <span className="text-white">限额</span>
                  <span className="font-medium text-white">
                    {formatAmount(listing.minAmount)} - {formatAmount(listing.maxAmount)} USDT
                  </span>
                </div>
                {listing.type === 2 && (
                  <div className="flex justify-between">
                    <span className="text-white">保证金余额</span>
                    <span className="font-medium text-white">{formatAmount(depositBalance)} USDT</span>
                  </div>
                )}
                <div className="flex justify-between text-sm">
                  <span className="text-white">创建时间</span>
                  <span className="text-white">
                    {new Date(listing.createdAt).toLocaleString('zh-CN')}
                  </span>
                </div>
              </div>

              <div className="flex gap-2 mt-4 pt-4 border-t">
                <Button
                  variant="outline"
                  size="sm"
                  className="flex-1"
                  onClick={() => handleEdit(listing)}
                >
                  <Edit className="h-4 w-4 mr-1" />
                  编辑
                </Button>
                <Button
                  variant="outline"
                  size="sm"
                  className="flex-1 text-red-500 border-red-200 hover:bg-red-50 hover:text-red-600"
                  onClick={() => setPendingDeleteId(listing.id)}
                >
                  <Trash2 className="h-4 w-4 mr-1" />
                  删除
                </Button>
              </div>
            </Card>
          ))
        ) : (
          <Card className="p-12 text-center col-span-2">
            <p className="text-gray-500">暂无挂单</p>
            <Button onClick={handleCreate} className="mt-4">
              创建第一个挂单
            </Button>
          </Card>
        )}
      </div>

      {/* 创建/编辑对话框 */}
      <Dialog open={showDialog} onOpenChange={setShowDialog}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{editingId ? '编辑挂单' : '创建挂单'}</DialogTitle>
            <DialogDescription>
              {editingId ? '修改挂单信息' : '填写挂单信息'}
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
            {!editingId && (
              <div>
                <Label htmlFor="type">类型</Label>
                <Select
                  value={typeValue}
                  onValueChange={(value) => setValue('type', value as '1' | '2')}
                >
                  <SelectTrigger>
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectItem value="1">买入</SelectItem>
                    <SelectItem value="2">卖出</SelectItem>
                  </SelectContent>
                </Select>
              </div>
            )}

            <div>
              <Label>收款方式（可多选）</Label>
              {enabledMethods.length === 0 ? (
                <p className="text-sm text-orange-600 mt-2">您尚未启用任何收款方式，请先到「收款方式」页面添加并启用</p>
              ) : (
                <div className="flex gap-4 mt-2">
                  {enabledMethods.map((val) => (
                    <label key={val} className="flex items-center gap-2 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={paymentMethodsValue.includes(val)}
                        onChange={(e) => {
                          const cur = paymentMethodsValue || [];
                          if (e.target.checked) {
                            setValue('paymentMethods', [...cur, val] as any, { shouldValidate: true });
                          } else {
                            setValue('paymentMethods', cur.filter((m: string) => m !== val) as any, { shouldValidate: true });
                          }
                        }}
                        className="w-4 h-4 rounded border-gray-300"
                      />
                      <span className="text-sm">{payLabelMap[val] || val}</span>
                    </label>
                  ))}
                </div>
              )}
              {errors.paymentMethods && (
                <p className="text-sm text-red-600 mt-1">{errors.paymentMethods.message}</p>
              )}
            </div>

            <div>
              <Label htmlFor="price">单价 (CNY/USDT)</Label>
              <Input
                id="price"
                type="text"
                placeholder="自动获取基础汇率"
                {...register('price')}
                readOnly
                className="[appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
              />
              
              {errors.price && (
                <p className="text-sm text-red-600 mt-1">{errors.price.message}</p>
              )}
            </div>

            <div className="grid grid-cols-2 gap-4">
              <div>
                <Label htmlFor="minAmount">最小金额 (USDT)</Label>
                <Input
                  id="minAmount"
                  type="text"
                  inputMode="decimal"
                  placeholder={`最低 ${MIN_USDT} USDT`}
                  {...register('minAmount')}
                />
                {errors.minAmount && (
                  <p className="text-sm text-red-600 mt-1">{errors.minAmount.message}</p>
                )}
              </div>
              <div>
                <Label htmlFor="maxAmount">最大金额 (USDT)</Label>
                <Input
                  id="maxAmount"
                  type="text"
                  inputMode="decimal"
                  placeholder=""
                  {...register('maxAmount')}
                />
                {errors.maxAmount && (
                  <p className="text-sm text-red-600 mt-1">{errors.maxAmount.message}</p>
                )}
              </div>
            </div>

            {typeValue === '2' && (
              <div className="rounded-lg bg-muted/50 p-3">
                <div className="flex justify-between items-center">
                  <span className="text-sm text-muted-foreground">保证金余额</span>
                  <span className="font-semibold text-lg">{formatAmount(depositBalance)} USDT</span>
                </div>
                <p className="text-xs text-muted-foreground mt-1">
                  卖出挂单接单时自动从保证金余额中匹配，最大金额不可超过保证金余额
                </p>
              </div>
            )}

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setShowDialog(false)}>
                取消
              </Button>
              <Button type="submit" disabled={createListing.isPending || updateListing.isPending}>
                {editingId ? '更新' : '创建'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* 关闭全局开关确认 */}
      <Dialog open={showSwitchConfirm} onOpenChange={setShowSwitchConfirm}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>确认关闭全局开关？</DialogTitle>
            <DialogDescription>
              关闭后：所有启用挂单将被停用，用户端不再展示您的挂单，也不会接到新订单。
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowSwitchConfirm(false)}>
              取消
            </Button>
            <Button
              variant="destructive"
              disabled={toggleGlobalSwitch.isPending}
              onClick={() => {
                toggleGlobalSwitch.mutate(0);
                setShowSwitchConfirm(false);
              }}
            >
              确认关闭
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* 删除挂单确认 */}
      <Dialog
        open={pendingDeleteId !== null}
        onOpenChange={(open) => {
          if (!open) setPendingDeleteId(null);
        }}
      >
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>确认删除挂单？</DialogTitle>
            <DialogDescription>
              删除后无法恢复。若您有进行中的订单，系统将拒绝删除并提示原因。
            </DialogDescription>
          </DialogHeader>
          <DialogFooter className="gap-2 sm:gap-0">
            <Button
              type="button"
              variant="outline"
              onClick={() => setPendingDeleteId(null)}
              disabled={deleteListing.isPending}
            >
              取消
            </Button>
            <Button
              type="button"
              variant="destructive"
              disabled={deleteListing.isPending}
              onClick={() => void confirmDeleteListing()}
            >
              {deleteListing.isPending ? '删除中…' : '确认删除'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* 收款方式未启用引导弹框 */}
      <Dialog open={!!payMethodWarning} onOpenChange={(open) => { if (!open) setPayMethodWarning(null); }}>
        <DialogContent className="max-w-sm rounded-xl">
          <DialogHeader>
            <DialogTitle>收款方式未启用</DialogTitle>
            <DialogDescription>{payMethodWarning}</DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex-row gap-3 sm:gap-3">
            <Button variant="outline" className="flex-1" onClick={() => setPayMethodWarning(null)}>
              取消
            </Button>
            <Button className="flex-1" onClick={() => { setPayMethodWarning(null); router.push('/asset/payment-methods'); }}>
              去设置收款方式
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
