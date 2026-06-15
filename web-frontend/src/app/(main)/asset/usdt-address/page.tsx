'use client';

import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useToast } from '@/components/ui/use-toast';
import api from '@/lib/api';
import { Wallet, Save } from 'lucide-react';

export default function UsdtAddressPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [address, setAddress] = useState('');
  const [remark, setRemark] = useState('');
  const [payword, setPayword] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['user-wallet-address-default'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: any }>('/escrow/user-wallet-address/default');
      return res.data;
    },
    onSuccess: (d) => {
      setAddress(d?.address || '');
      setRemark(d?.remark || '');
    },
  });

  const saveMutation = useMutation({
    mutationFn: async () => {
      return api.post('/escrow/user-wallet-address/default', {
        address,
        remark,
        payword,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['user-wallet-address-default'] });
      setPayword('');
      toast({ title: '保存成功' });
    },
    onError: (e: any) => {
      toast({ title: '保存失败', description: e?.message || e?.response?.data?.message || '请稍后重试', variant: 'destructive' });
    },
  });

  return (
    <div>
      <Header title="收U地址" />
      <div className="p-4 space-y-4">
        <Alert className="bg-orange-50 border-orange-200">
          <AlertDescription className="text-sm text-orange-700">
            仅支持 TRON 地址（T 开头，34位）。修改需要验证交易密码，请仔细核对地址，保存后不可撤回链上转账。
          </AlertDescription>
        </Alert>

        <Card>
          <CardHeader className="pb-2">
            <CardTitle className="text-base flex items-center gap-2">
              <Wallet className="w-4 h-4" />
              默认收U地址（TRC20）
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <div>
              <Label>地址 *</Label>
              <Input
                value={address}
                onChange={(e) => setAddress(e.target.value)}
                placeholder="T开头的34位TRON地址"
                disabled={isLoading || saveMutation.isPending}
              />
              <div className="text-xs text-muted-foreground mt-1">
                TRON地址格式：T开头，34位字符
              </div>
            </div>

            <div>
              <Label>备注</Label>
              <Input
                value={remark}
                onChange={(e) => setRemark(e.target.value)}
                placeholder="例如：币安/OKX/自托管"
                disabled={isLoading || saveMutation.isPending}
              />
            </div>

            <div>
              <Label>交易密码 *</Label>
              <Input
                type="password"
                value={payword}
                onChange={(e) => setPayword(e.target.value)}
                placeholder="请输入交易密码"
                disabled={isLoading || saveMutation.isPending}
              />
            </div>

            <Button
              className="w-full"
              onClick={() => saveMutation.mutate()}
              disabled={saveMutation.isPending || !address || !payword}
            >
              <Save className="w-4 h-4 mr-2" />
              {saveMutation.isPending ? '保存中...' : '保存'}
            </Button>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}

