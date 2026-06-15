'use client';

import { useState } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { Badge } from '@/components/ui/badge';
import api from '@/lib/api';
import { AlertCircle, CheckCircle, Clock, XCircle, ArrowRight, Mail } from 'lucide-react';
import { useUserStore } from '@/stores/user';
import { BindEmailDialog } from '@/components/bind-email-dialog';
import { useCurrentUser } from '@/hooks/api/use-auth';

const STATUS_MAP = {
  0: { label: '待审核', icon: Clock, color: 'bg-yellow-100 text-yellow-800' },
  1: { label: '审核通过', icon: CheckCircle, color: 'bg-blue-100 text-blue-800' },
  2: { label: '处理中', icon: Clock, color: 'bg-blue-100 text-blue-800' },
  3: { label: '已完成', icon: CheckCircle, color: 'bg-green-100 text-green-800' },
  4: { label: '已拒绝', icon: XCircle, color: 'bg-red-100 text-red-800' },
};

export default function WithdrawPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const userBalance = useUserStore((s) => s.balance);

  const [toAddress, setToAddress] = useState('');
  const [amount, setAmount] = useState('');
  const [tradePassword, setTradePassword] = useState('');
  const [smsCode, setSmsCode] = useState('');
  const [countdown, setCountdown] = useState(0);
  const [showBindEmail, setShowBindEmail] = useState(false);
  const user = useUserStore((s) => s.user);
  const { refetch: refetchUser } = useCurrentUser();

  // 获取Gas费
  const { data: gasFeeData } = useQuery({
    queryKey: ['gas-fee'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { gas_fee: number; network: string; estimated_time: string } }>('/escrow/crypto/gas-fee');
      return res.data;
    },
  });

  // 获取提币记录
  const { data: recordsData, isLoading: recordsLoading } = useQuery({
    queryKey: ['withdraw-records'],
    queryFn: async () => {
      const res = await api.get<{ code: number; data: { list: any[]; total: number } }>('/escrow/crypto/withdraw-records');
      return res.data;
    },
  });

  const sendSmsMutation = useMutation({
    mutationFn: async () => {
      if (!amount || parseFloat(amount) < 10) {
        throw new Error('请先输入有效的提币金额');
      }
      return api.post('/escrow/crypto/withdraw/send-sms', { amount: parseFloat(amount), verify_type: 'email' });
    },
    onSuccess: () => {
      setCountdown(60);
      const timer = setInterval(() => {
        setCountdown((prev) => {
          if (prev <= 1) {
            clearInterval(timer);
            return 0;
          }
          return prev - 1;
        });
      }, 1000);
      toast({
        title: '验证码已发送',
        description: '请查收邮箱',
      });
    },
    onError: (error: any) => {
      toast({
        title: '发送失败',
        description: error.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  const withdrawMutation = useMutation({
    mutationFn: async () => {
      const payload: any = {
        to_address: toAddress,
        amount: parseFloat(amount),
        trade_password: tradePassword,
      };
      payload.email_code = smsCode;
      return api.post('/escrow/crypto/withdraw/apply', payload);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['withdraw-records'] });
      queryClient.invalidateQueries({ queryKey: ['user-info'] });
      setToAddress('');
      setAmount('');
      setTradePassword('');
      setSmsCode('');
      toast({
        title: '提币申请已提交',
        description: '请等待审核',
      });
    },
    onError: (error: any) => {
      toast({
        title: '申请失败',
        description: error.response?.data?.message || '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  const gasFee = gasFeeData?.gas_fee || 0.5;
  const actualAmount = amount ? Math.max(0, parseFloat(amount) - gasFee) : 0;

  const handleSubmit = () => {
    if (!toAddress || !amount || !tradePassword || !smsCode) {
      toast({
        title: '请填写完整信息',
        variant: 'destructive',
      });
      return;
    }

    // 验证地址格式
    if (!/^T[1-9A-HJ-NP-Za-km-z]{33}$/.test(toAddress)) {
      toast({
        title: '提币地址格式错误',
        description: '请输入有效的TRON地址（T开头）',
        variant: 'destructive',
      });
      return;
    }

    // 验证金额
    if (parseFloat(amount) < 10) {
      toast({
        title: '提币金额过小',
        description: '最小提币金额为 10 USDT',
        variant: 'destructive',
      });
      return;
    }

    if (parseFloat(amount) > userBalance) {
      toast({
        title: '余额不足',
        variant: 'destructive',
      });
      return;
    }

    withdrawMutation.mutate();
  };

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl">
      <h1 className="text-2xl font-bold mb-6">提币</h1>

      {/* 安全提示 */}
      <Alert className="mb-6">
        <AlertCircle className="h-4 w-4" />
        <AlertDescription>
          <div className="space-y-1">
            <p className="font-semibold">提币提示：</p>
            <ul className="list-disc list-inside text-sm space-y-1">
              <li>请务必确认提币地址正确，转账后无法撤回</li>
              <li>仅支持 <strong>TRON 网络</strong> 的 <strong>USDT</strong> 提币</li>
              <li>最小提币金额：<strong>10 USDT</strong></li>
              <li>Gas费：<strong>{gasFee} USDT</strong></li>
              <li>预计到账时间：<strong>{gasFeeData?.estimated_time || '3-5分钟'}</strong></li>
            </ul>
          </div>
        </AlertDescription>
      </Alert>

      {/* 提币表单 */}
      <Card className="p-6 mb-6">
        <h2 className="text-lg font-semibold mb-4">提币申请</h2>

        <div className="space-y-4">
          {/* 余额显示 */}
          <div className="bg-blue-50 p-4 rounded-lg">
            <div className="text-sm text-gray-600 mb-1">可用余额</div>
            <div className="text-2xl font-bold text-blue-600">{userBalance} USDT</div>
          </div>

          {/* 提币地址 */}
          <div>
            <Label htmlFor="address">提币地址 *</Label>
            <Input
              id="address"
              placeholder="请输入TRON地址（T开头）"
              value={toAddress}
              onChange={(e) => setToAddress(e.target.value)}
              disabled={withdrawMutation.isPending}
            />
          </div>

          {/* 提币金额 */}
          <div>
            <Label htmlFor="amount">提币金额 *</Label>
            <Input
              id="amount"
              type="text"
              inputMode="decimal"
              placeholder="最小提币金额 10 USDT"
              value={amount}
              onChange={(e) => {
                const v = e.target.value;
                if (v === '' || /^\d*\.?\d*$/.test(v)) setAmount(v);
              }}
              disabled={withdrawMutation.isPending}
            />
            <div className="flex justify-between mt-2 text-sm text-gray-500">
              <span>Gas费: {gasFee} USDT</span>
              <span>实际到账: {actualAmount.toFixed(2)} USDT</span>
            </div>
          </div>

          {/* 交易密码 */}
          <div>
            <Label htmlFor="trade-password">交易密码 *</Label>
            <Input
              id="trade-password"
              type="password"
              placeholder="请输入交易密码"
              value={tradePassword}
              onChange={(e) => setTradePassword(e.target.value)}
              disabled={withdrawMutation.isPending}
            />
          </div>

          {/* 邮箱验证码 */}
          <div>
            <Label className="flex items-center gap-1"><Mail className="w-3.5 h-3.5" /> 邮箱验证码 *</Label>
            <div className="flex gap-2 mt-1">
              <Input
                placeholder="请输入邮箱验证码"
                value={smsCode}
                onChange={(e) => setSmsCode(e.target.value)}
                disabled={withdrawMutation.isPending}
              />
              <Button
                variant="outline"
                onClick={() => {
                  if (!user?.email) { setShowBindEmail(true); return; }
                  sendSmsMutation.mutate();
                }}
                disabled={countdown > 0 || sendSmsMutation.isPending}
                className="whitespace-nowrap"
              >
                {countdown > 0 ? `${countdown}秒` : '发送验证码'}
              </Button>
            </div>
          </div>

          {/* 提交按钮 */}
          <Button
            className="w-full"
            size="lg"
            onClick={handleSubmit}
            disabled={withdrawMutation.isPending}
          >
            <ArrowRight className="h-4 w-4 mr-2" />
            提交申请
          </Button>
        </div>
      </Card>

      {/* 提币记录 */}
      <Card className="p-6">
        <h2 className="text-lg font-semibold mb-4">提币记录</h2>

        {recordsLoading ? (
          <div className="space-y-3">
            {[1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-20 w-full" />
            ))}
          </div>
        ) : recordsData?.list && recordsData.list.length > 0 ? (
          <div className="space-y-3">
            {recordsData.list.map((record: any) => {
              const statusInfo = STATUS_MAP[record.status as keyof typeof STATUS_MAP];
              const StatusIcon = statusInfo.icon;

              return (
                <div
                  key={record.id}
                  className="border rounded-lg p-4 hover:bg-gray-50 transition-colors"
                >
                  <div className="flex items-start justify-between mb-2">
                    <div className="flex-1">
                      <div className="flex items-center gap-2 mb-1">
                        <span className="font-medium">-{record.amount} USDT</span>
                        <Badge className={statusInfo.color}>
                          <StatusIcon className="h-3 w-3 mr-1" />
                          {statusInfo.label}
                        </Badge>
                      </div>
                      <div className="text-xs text-gray-500 space-y-1">
                        <div>地址: {record.toAddress.substring(0, 20)}...</div>
                        <div>Gas费: {record.gasFee} USDT | 实际到账: {record.actualAmount} USDT</div>
                        {record.txid && <div>TXID: {record.txid.substring(0, 20)}...</div>}
                        {record.rejectReason && (
                          <div className="text-red-600">拒绝原因: {record.rejectReason}</div>
                        )}
                        <div>{new Date(record.createdAt).toLocaleString('zh-CN')}</div>
                      </div>
                    </div>
                    {record.txid && (
                      <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => window.open(`https://tronscan.org/#/transaction/${record.txid}`, '_blank')}
                      >
                        查看
                      </Button>
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        ) : (
          <div className="text-center text-gray-400 py-8">
            暂无提币记录
          </div>
        )}
      </Card>

      <BindEmailDialog
        open={showBindEmail}
        onClose={() => setShowBindEmail(false)}
        onSuccess={() => refetchUser()}
      />
    </div>
  );
}
