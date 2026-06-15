'use client';

import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { useToast } from '@/components/ui/use-toast';
import api from '@/lib/api';
import { CreditCard, Plus, Trash2, ToggleLeft, ToggleRight, ArrowLeft } from 'lucide-react';
import { useRouter } from 'next/navigation';

type PayType = 'bank' | 'alipay' | 'wechat';

export default function MerchantPaymentMethodsPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const router = useRouter();
  const [activeType, setActiveType] = useState<PayType>('bank');

  const [accountNumber, setAccountNumber] = useState('');
  const [bankName, setBankName] = useState('');
  const [bankBranch, setBankBranch] = useState('');
  const [qrCodeUrl, setQrCodeUrl] = useState('');
  const [uploading, setUploading] = useState(false);

  const { data: listData, isLoading } = useQuery({
    queryKey: ['merchant-payment-methods'],
    queryFn: async () => {
      const res: any = await api.get('/escrow/payment-method/my-list');
      return res.data || res;
    },
  });

  const { data: kycData } = useQuery({
    queryKey: ['user-kyc-info'],
    queryFn: async () => {
      const res: any = await api.get('/escrow/user/kyc/info');
      return res.data || res;
    },
  });
  const kycName = kycData?.realName || kycData?.real_name || '';

  const list = listData || [];

  const resetForm = () => {
    setAccountNumber('');
    setBankName('');
    setBankBranch('');
    setQrCodeUrl('');
  };

  const addMutation = useMutation({
    mutationFn: async () => {
      return api.post('/escrow/payment-method/add', {
        type: activeType,
        account_number: accountNumber,
        bank_name: activeType === 'bank' ? bankName : undefined,
        bank_branch: activeType === 'bank' ? bankBranch : undefined,
        qr_code_url: qrCodeUrl || undefined,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-payment-methods'] });
      resetForm();
      toast({ title: '添加成功' });
    },
    onError: (e: any) => {
      toast({
        title: '添加失败',
        description: e?.response?.data?.message || e?.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  const toggleMutation = useMutation({
    mutationFn: async (method: any) => {
      return api.put(`/escrow/payment-method/${method.id}`, {
        is_enabled: method.isEnabled ? 0 : 1,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-payment-methods'] });
      toast({ title: '已更新' });
    },
    onError: (e: any) => {
      toast({
        title: '操作失败',
        description: e?.response?.data?.message || e?.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async (method: any) => {
      return api.delete(`/escrow/payment-method/${method.id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-payment-methods'] });
      toast({ title: '删除成功' });
    },
    onError: (e: any) => {
      toast({
        title: '删除失败',
        description: e?.response?.data?.message || e?.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  const handleUploadImage = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (!file.type.startsWith('image/')) {
      toast({ title: '请选择图片文件', variant: 'destructive' });
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      toast({ title: '图片不能超过5MB', variant: 'destructive' });
      return;
    }
    try {
      setUploading(true);
      const formData = new FormData();
      formData.append('file', file);
      formData.append('type', 'payment');
      const res: any = await api.post('/escrow/upload/image', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      const url = res?.data?.url || res?.url;
      if (url) {
        setQrCodeUrl(url);
        toast({ title: '上传成功' });
      } else {
        throw new Error('上传返回数据异常');
      }
    } catch (error: any) {
      toast({ title: '上传失败', description: error?.message || '请稍后重试', variant: 'destructive' });
    } finally {
      setUploading(false);
    }
  };

  const typeLabel = (t: string) => {
    if (t === 'bank') return '银行卡';
    if (t === 'alipay') return '支付宝';
    if (t === 'wechat') return '微信';
    return t;
  };

  const canSubmit = kycName && accountNumber && (activeType !== 'bank' || bankName);

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl">
      <Button variant="ghost" onClick={() => router.back()} className="mb-4">
        <ArrowLeft className="h-4 w-4 mr-2" />
        返回
      </Button>

      <h1 className="text-2xl font-bold mb-6">承兑商收款方式</h1>

      <Alert className="mb-4 bg-orange-50 border-orange-200">
        <AlertDescription className="text-sm text-orange-700">
          收款人姓名自动使用实名认证姓名，不可修改。至少启用一种收款方式才能接单。
        </AlertDescription>
      </Alert>

      <Card className="mb-6">
        <CardHeader className="pb-2">
          <CardTitle className="text-base flex items-center gap-2">
            <CreditCard className="w-4 h-4" />
            新增收款方式
          </CardTitle>
        </CardHeader>
        <CardContent className="space-y-4">
          <Tabs value={activeType} onValueChange={(v) => { setActiveType(v as PayType); resetForm(); }}>
            <TabsList className="grid w-full grid-cols-3">
              <TabsTrigger value="bank">银行卡</TabsTrigger>
              <TabsTrigger value="alipay">支付宝</TabsTrigger>
              <TabsTrigger value="wechat">微信</TabsTrigger>
            </TabsList>

            <TabsContent value="bank" className="space-y-3">
              <div>
                <Label>收款人姓名</Label>
                <Input value={kycName} disabled className="bg-gray-50" />
                <p className="text-xs text-muted-foreground mt-1">自动使用实名认证姓名，不可修改</p>
              </div>
              <div>
                <Label>银行名称 *</Label>
                <Input value={bankName} onChange={(e) => setBankName(e.target.value)} placeholder="例如：招商银行" />
              </div>
              <div>
                <Label>银行卡号 *</Label>
                <Input value={accountNumber} onChange={(e) => setAccountNumber(e.target.value)} placeholder="请输入银行卡号" />
              </div>
              <div>
                <Label>开户支行（选填）</Label>
                <Input value={bankBranch} onChange={(e) => setBankBranch(e.target.value)} placeholder="例如：XX支行" />
              </div>
            </TabsContent>

            <TabsContent value="alipay" className="space-y-3">
              <div>
                <Label>收款人姓名</Label>
                <Input value={kycName} disabled className="bg-gray-50" />
                <p className="text-xs text-muted-foreground mt-1">自动使用实名认证姓名，不可修改</p>
              </div>
              <div>
                <Label>支付宝账号 *</Label>
                <Input value={accountNumber} onChange={(e) => setAccountNumber(e.target.value)} placeholder="手机号/邮箱" />
              </div>
              <div>
                <Label>收款码（选填）</Label>
                {qrCodeUrl ? (
                  <div className="space-y-2">
                    <img src={qrCodeUrl} alt="收款码" className="w-32 h-32 object-cover rounded border" />
                    <Button type="button" variant="outline" size="sm" onClick={() => setQrCodeUrl('')}>重新上传</Button>
                  </div>
                ) : (
                  <div>
                    <Input type="file" accept="image/*" onChange={handleUploadImage} disabled={uploading} />
                    {uploading && <p className="text-sm text-muted-foreground mt-1">上传中...</p>}
                  </div>
                )}
              </div>
            </TabsContent>

            <TabsContent value="wechat" className="space-y-3">
              <div>
                <Label>收款人姓名</Label>
                <Input value={kycName} disabled className="bg-gray-50" />
                <p className="text-xs text-muted-foreground mt-1">自动使用实名认证姓名，不可修改</p>
              </div>
              <div>
                <Label>微信号 *</Label>
                <Input value={accountNumber} onChange={(e) => setAccountNumber(e.target.value)} placeholder="请输入微信号" />
              </div>
              <div>
                <Label>收款码（选填）</Label>
                {qrCodeUrl ? (
                  <div className="space-y-2">
                    <img src={qrCodeUrl} alt="收款码" className="w-32 h-32 object-cover rounded border" />
                    <Button type="button" variant="outline" size="sm" onClick={() => setQrCodeUrl('')}>重新上传</Button>
                  </div>
                ) : (
                  <div>
                    <Input type="file" accept="image/*" onChange={handleUploadImage} disabled={uploading} />
                    {uploading && <p className="text-sm text-muted-foreground mt-1">上传中...</p>}
                  </div>
                )}
              </div>
            </TabsContent>
          </Tabs>

          <Button
            className="w-full"
            onClick={() => addMutation.mutate()}
            disabled={addMutation.isPending || !canSubmit}
          >
            <Plus className="w-4 h-4 mr-2" />
            {addMutation.isPending ? '提交中...' : '添加'}
          </Button>
        </CardContent>
      </Card>

      <Card>
        <CardHeader className="pb-2">
          <CardTitle className="text-base">已添加的收款方式</CardTitle>
        </CardHeader>
        <CardContent>
          {isLoading ? (
            <div className="text-center py-8 text-muted-foreground">加载中...</div>
          ) : list.length ? (
            <div className="space-y-3">
              {list.map((m: any) => (
                <div key={m.id} className="border rounded-lg p-4">
                  <div className="flex items-start justify-between">
                    <div className="space-y-1">
                      <div className="flex items-center gap-2">
                        <Badge variant="outline">{typeLabel(m.type)}</Badge>
                        <Badge variant={m.isEnabled ? 'default' : 'secondary'}>
                          {m.isEnabled ? '已启用' : '已停用'}
                        </Badge>
                      </div>
                      <div className="text-sm font-medium mt-2">{m.accountName}</div>
                      <div className="text-sm text-muted-foreground font-mono">
                        {m.type === 'bank' ? `${m.bankName || ''} · ${m.accountNumber}` : m.accountNumber}
                      </div>
                      {m.bankBranch && (
                        <div className="text-xs text-muted-foreground">支行：{m.bankBranch}</div>
                      )}
                      {m.qrCodeUrl && (
                        <img src={m.qrCodeUrl} alt="收款码" className="w-20 h-20 mt-2 rounded border" />
                      )}
                    </div>
                    <div className="flex items-center gap-2">
                      <Button
                        variant="outline"
                        size="sm"
                        onClick={() => toggleMutation.mutate(m)}
                        disabled={toggleMutation.isPending}
                      >
                        {m.isEnabled ? <ToggleRight className="w-4 h-4 mr-1" /> : <ToggleLeft className="w-4 h-4 mr-1" />}
                        {m.isEnabled ? '停用' : '启用'}
                      </Button>
                      <Button
                        variant="destructive"
                        size="sm"
                        onClick={() => {
                          if (confirm('确定删除该收款方式？')) deleteMutation.mutate(m);
                        }}
                        disabled={deleteMutation.isPending}
                      >
                        <Trash2 className="w-4 h-4" />
                      </Button>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          ) : (
            <div className="text-center py-8 text-muted-foreground">
              暂无收款方式，请先添加
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
