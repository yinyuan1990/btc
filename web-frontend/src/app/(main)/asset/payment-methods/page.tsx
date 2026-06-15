'use client';

import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { useToast } from '@/components/ui/use-toast';
import api from '@/lib/api';
import { CreditCard, Plus, Trash2, Star, ToggleLeft, ToggleRight } from 'lucide-react';

type PayType = 'bank_card' | 'alipay' | 'wechat';

export default function PaymentMethodsPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [activeType, setActiveType] = useState<PayType>('bank_card');

  const [bankName, setBankName] = useState('');
  const [cardNo, setCardNo] = useState('');
  const [openBank, setOpenBank] = useState('');
  const [codeImg, setCodeImg] = useState('');
  const [uploading, setUploading] = useState(false);

  const { data: listData, isLoading } = useQuery({
    queryKey: ['user-payments'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: any[] }>('/escrow/user-payment/my-list');
      return res.data;
    },
  });

  const list = listData || [];

  const addMutation = useMutation({
    mutationFn: async () => {
      return api.post('/escrow/user-payment/add', {
        pay_type: activeType,
        bank_name: activeType === 'bank_card' ? bankName : undefined,
        card_no: cardNo,
        open_bank: activeType === 'bank_card' ? openBank : undefined,
        code_img: codeImg || undefined,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-payments'] });
      setBankName('');
      setCardNo('');
      setOpenBank('');
      setCodeImg('');
      toast({ title: '添加成功' });
    },
    onError: (e: any) => {
      toast({ title: '添加失败', description: e?.message || e?.response?.data?.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const toggleMutation = useMutation({
    mutationFn: async (p: any) => {
      return api.put(`/escrow/user-payment/${p.id}`, { status: p.status ? 0 : 1 });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-payments'] });
      toast({ title: '已更新' });
    },
    onError: (e: any) => {
      toast({ title: '操作失败', description: e?.message || e?.response?.data?.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const toggleTypeMutation = useMutation({
    mutationFn: async ({ items, enable }: { items: any[]; enable: boolean }) => {
      for (const p of items) {
        await api.put(`/escrow/user-payment/${p.id}`, { status: enable ? 1 : 0 });
      }
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-payments'] });
      toast({ title: '已更新' });
    },
    onError: (e: any) => {
      toast({ title: '操作失败', description: e?.response?.data?.message || e?.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const deleteMutation = useMutation({
    mutationFn: async (p: any) => {
      return api.delete(`/escrow/user-payment/${p.id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-payments'] });
      toast({ title: '删除成功' });
    },
    onError: (e: any) => {
      toast({ title: '删除失败', description: e?.message || e?.response?.data?.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const setDefaultMutation = useMutation({
    mutationFn: async (p: any) => {
      return api.post(`/escrow/user-payment/${p.id}/set-default`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-payments'] });
      toast({ title: '已设为默认' });
    },
    onError: (e: any) => {
      toast({ title: '操作失败', description: e?.response?.data?.message || e?.message || '请稍后重试', variant: 'destructive' });
    },
  });

  // 上传图片
  const handleUploadImage = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    if (!file.type.startsWith('image/')) {
      toast({ title: '文件类型错误', description: '请选择图片文件', variant: 'destructive' });
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      toast({ title: '文件过大', description: '图片大小不能超过5MB', variant: 'destructive' });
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
        setCodeImg(url);
        toast({ title: '上传成功' });
      } else {
        throw new Error('上传返回数据异常');
      }
    } catch (error: any) {
      console.error('上传失败:', error);
      toast({ 
        title: '上传失败', 
        description: error?.message || '请稍后重试', 
        variant: 'destructive' 
      });
    } finally {
      setUploading(false);
    }
  };

  return (
    <div>
      <Header title="收款方式" />
      <div className="p-4 space-y-4">
        <Alert className="bg-orange-50 border-orange-200">
          <AlertDescription className="text-sm text-orange-700">
            实名姓名将自动带入且不可修改；至少需要启用一种收款方式。
          </AlertDescription>
        </Alert>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-base flex items-center gap-2">
              <CreditCard className="w-4 h-4" />
              新增收款方式
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <Tabs value={activeType} onValueChange={(v) => setActiveType(v as PayType)}>
              <TabsList className="grid w-full grid-cols-3">
                <TabsTrigger value="bank_card">银行卡</TabsTrigger>
                <TabsTrigger value="alipay">支付宝</TabsTrigger>
                <TabsTrigger value="wechat">微信</TabsTrigger>
              </TabsList>

              <TabsContent value="bank_card" className="space-y-3">
                <div>
                  <Label>银行名称 *</Label>
                  <Input value={bankName} onChange={(e) => setBankName(e.target.value)} placeholder="例如：招商银行" />
                </div>
                <div>
                  <Label>银行卡号 *</Label>
                  <Input value={cardNo} onChange={(e) => setCardNo(e.target.value)} placeholder="请输入银行卡号" />
                </div>
                <div>
                  <Label>开户支行</Label>
                  <Input value={openBank} onChange={(e) => setOpenBank(e.target.value)} placeholder="例如：XX支行" />
                </div>
              </TabsContent>

              <TabsContent value="alipay" className="space-y-3">
                <div>
                  <Label>支付宝账号 *</Label>
                  <Input value={cardNo} onChange={(e) => setCardNo(e.target.value)} placeholder="手机号/邮箱" />
                </div>
                <div>
                  <Label>收款码（可选）</Label>
                  {codeImg ? (
                    <div className="space-y-2">
                      <img src={codeImg} alt="收款码" className="w-32 h-32 object-cover rounded border" />
                      <Button 
                        type="button" 
                        variant="outline" 
                        size="sm" 
                        onClick={() => setCodeImg('')}
                      >
                        重新上传
                      </Button>
                    </div>
                  ) : (
                    <div>
                      <Input
                        type="file"
                        accept="image/*"
                        onChange={handleUploadImage}
                        disabled={uploading}
                      />
                      {uploading && <p className="text-sm text-muted-foreground mt-1">上传中...</p>}
                    </div>
                  )}
                </div>
              </TabsContent>

              <TabsContent value="wechat" className="space-y-3">
                <div>
                  <Label>微信号 *</Label>
                  <Input value={cardNo} onChange={(e) => setCardNo(e.target.value)} placeholder="请输入微信号" />
                </div>
                <div>
                  <Label>收款码（可选）</Label>
                  {codeImg ? (
                    <div className="space-y-2">
                      <img src={codeImg} alt="收款码" className="w-32 h-32 object-cover rounded border" />
                      <Button 
                        type="button" 
                        variant="outline" 
                        size="sm" 
                        onClick={() => setCodeImg('')}
                      >
                        重新上传
                      </Button>
                    </div>
                  ) : (
                    <div>
                      <Input
                        type="file"
                        accept="image/*"
                        onChange={handleUploadImage}
                        disabled={uploading}
                      />
                      {uploading && <p className="text-sm text-muted-foreground mt-1">上传中...</p>}
                    </div>
                  )}
                </div>
              </TabsContent>
            </Tabs>

            <Button
              className="w-full"
              onClick={() => addMutation.mutate()}
              disabled={addMutation.isPending || !cardNo || (activeType === 'bank_card' && !bankName)}
            >
              <Plus className="w-4 h-4 mr-2" />
              {addMutation.isPending ? '提交中...' : '添加'}
            </Button>
          </CardContent>
        </Card>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-base">我的收款方式</CardTitle>
          </CardHeader>
          <CardContent>
            {isLoading ? (
              <div className="text-center py-8 text-muted-foreground">加载中...</div>
            ) : list.length ? (
              <div className="space-y-4">
                {(['bank_card', 'alipay', 'wechat'] as const).map((payType) => {
                  const items = list.filter((p: any) => p.payType === payType);
                  if (items.length === 0) return null;
                  const typeLabel = payType === 'bank_card' ? '银行卡' : payType === 'alipay' ? '支付宝' : '微信';
                  const isTypeEnabled = items.some((p: any) => p.status);
                  return (
                    <div key={payType} className="border rounded-lg overflow-hidden">
                      {/* 一级：支付类型 + 启用/停用开关 */}
                      <div className="flex items-center justify-between px-3 py-2.5 bg-muted/50">
                        <div className="flex items-center gap-1.5 min-w-0">
                          <CreditCard className="w-4 h-4 shrink-0" />
                          <span className="font-medium text-sm">{typeLabel}</span>
                          <span className="text-xs text-muted-foreground">({items.length})</span>
                        </div>
                        <Button
                          variant="outline"
                          size="sm"
                          className="shrink-0 ml-2 h-7 text-xs px-2"
                          disabled={toggleTypeMutation.isPending}
                          onClick={() => toggleTypeMutation.mutate({ items, enable: !isTypeEnabled })}
                        >
                          {isTypeEnabled ? <ToggleRight className="w-3.5 h-3.5 mr-1 text-green-500" /> : <ToggleLeft className="w-3.5 h-3.5 mr-1" />}
                          {isTypeEnabled ? '已启用' : '已停用'}
                        </Button>
                      </div>
                      {/* 二级：具体账号列表 */}
                      <div className="divide-y">
                        {items.map((p: any) => (
                          <div key={p.id} className="px-4 py-3 space-y-2">
                            <div className="flex items-center gap-2">
                              {p.isDefault ? (
                                <Badge className="bg-yellow-500 text-white text-xs shrink-0">默认</Badge>
                              ) : null}
                              <span className="text-sm truncate">
                                {payType === 'bank_card' ? `${p.bankName || ''} · ${p.cardNo}` : p.cardNo}
                              </span>
                            </div>
                            <div className="flex items-center justify-between">
                              <span className="text-xs text-muted-foreground">实名：{p.realName}</span>
                              <div className="flex items-center gap-2">
                                {isTypeEnabled && !p.isDefault ? (
                                  <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setDefaultMutation.mutate(p)}
                                    disabled={setDefaultMutation.isPending}
                                  >
                                    <Star className="w-3 h-3 mr-1" />
                                    默认
                                  </Button>
                                ) : null}
                                <Button
                                  variant="ghost"
                                  size="sm"
                                  className="text-destructive hover:text-destructive"
                                  onClick={() => {
                                    if (confirm('确定删除该收款方式？')) deleteMutation.mutate(p);
                                  }}
                                >
                                  <Trash2 className="w-4 h-4" />
                                </Button>
                              </div>
                            </div>
                          </div>
                        ))}
                      </div>
                    </div>
                  );
                })}
              </div>
            ) : (
              <div className="text-center py-8 text-muted-foreground">暂无收款方式</div>
            )}
          </CardContent>
        </Card>
      </div>
    </div>
  );
}

