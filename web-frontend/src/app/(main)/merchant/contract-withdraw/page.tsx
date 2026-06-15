'use client';

import { useState, useEffect } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useToast } from '@/components/ui/use-toast';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Wallet, ArrowLeft, CheckCircle2, AlertCircle, Loader2 } from 'lucide-react';
import { useRouter } from 'next/navigation';
import api from '@/lib/api';

interface WithdrawBalance {
  total_deposit: string;
  locked_in_orders: string;
  available_balance: string;
  fee: string;
  min_amount: string;
}

export default function UsdtWithdrawPage() {
  const { toast } = useToast();
  const router = useRouter();

  const [balance, setBalance] = useState<WithdrawBalance | null>(null);
  const [loading, setLoading] = useState(true);
  const [submitting, setSubmitting] = useState(false);
  const [success, setSuccess] = useState(false);

  const [toAddress, setToAddress] = useState('');
  const [amount, setAmount] = useState('');
  const [tradePassword, setTradePassword] = useState('');
  const [smsCode, setSmsCode] = useState('');
  const [smsSending, setSmsSending] = useState(false);
  const [smsCountdown, setSmsCountdown] = useState(0);

  useEffect(() => {
    fetchBalance();
  }, []);

  useEffect(() => {
    if (smsCountdown > 0) {
      const timer = setTimeout(() => setSmsCountdown(smsCountdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [smsCountdown]);

  const fetchBalance = async () => {
    try {
      setLoading(true);
      const res = await api.get('/api/escrow/crypto/withdraw/balance');
      setBalance(res.data.data);
    } catch (error: any) {
      toast({ title: '获取余额失败', variant: 'destructive' });
    } finally {
      setLoading(false);
    }
  };

  const sendSms = async () => {
    try {
      setSmsSending(true);
      await api.post('/api/escrow/crypto/withdraw/send-sms');
      toast({ title: '验证码已发送' });
      setSmsCountdown(60);
    } catch (error: any) {
      toast({
        title: '发送失败',
        description: error?.response?.data?.message || '请稍后重试',
        variant: 'destructive',
      });
    } finally {
      setSmsSending(false);
    }
  };

  const actualAmount = amount
    ? Math.max(0, parseFloat(amount) - parseFloat(balance?.fee || '1'))
    : 0;

  const handleSubmit = async () => {
    if (!toAddress.match(/^T[a-zA-Z1-9]{33}$/)) {
      toast({ title: '请输入正确的 TRON 地址（T 开头，34 位）', variant: 'destructive' });
      return;
    }
    const numAmount = parseFloat(amount);
    const available = parseFloat(balance?.available_balance || '0');
    const minAmount = parseFloat(balance?.min_amount || '2');

    if (!numAmount || numAmount < minAmount) {
      toast({ title: `最小提现金额 ${minAmount} USDT`, variant: 'destructive' });
      return;
    }
    if (numAmount > available) {
      toast({ title: '余额不足', variant: 'destructive' });
      return;
    }
    if (!tradePassword || tradePassword.length !== 6) {
      toast({ title: '请输入6位交易密码', variant: 'destructive' });
      return;
    }
    if (!smsCode || smsCode.length !== 6) {
      toast({ title: '请输入6位验证码', variant: 'destructive' });
      return;
    }

    try {
      setSubmitting(true);
      await api.post('/api/escrow/crypto/withdraw/apply', {
        to_address: toAddress,
        amount: numAmount,
        trade_password: tradePassword,
        sms_code: smsCode,
      });
      setSuccess(true);
      toast({ title: '提现申请已提交，等待平台审核' });
    } catch (error: any) {
      toast({
        title: '提现失败',
        description: error?.response?.data?.message || '请检查信息后重试',
        variant: 'destructive',
      });
    } finally {
      setSubmitting(false);
    }
  };

  if (loading) {
    return (
      <div className="flex justify-center items-center min-h-[400px]">
        <Loader2 className="animate-spin h-8 w-8 text-blue-500" />
      </div>
    );
  }

  if (success) {
    return (
      <div className="max-w-lg mx-auto p-6">
        <Card className="p-8 text-center">
          <CheckCircle2 className="h-16 w-16 text-green-500 mx-auto mb-4" />
          <h2 className="text-xl font-bold mb-2">提现申请已提交</h2>
          <p className="text-gray-500 mb-6">
            平台将在审核通过后自动将 USDT 转入您的地址
          </p>
          <p className="text-sm text-gray-400 mb-6 break-all">
            收款地址：{toAddress}
          </p>
          <div className="flex gap-3 justify-center">
            <Button variant="outline" onClick={() => router.back()}>
              <ArrowLeft className="h-4 w-4 mr-1" /> 返回
            </Button>
            <Button onClick={() => { setSuccess(false); setAmount(''); setToAddress(''); setTradePassword(''); setSmsCode(''); fetchBalance(); }}>
              继续提现
            </Button>
          </div>
        </Card>
      </div>
    );
  }

  return (
    <div className="max-w-lg mx-auto p-6">
      <div className="flex items-center mb-6">
        <Button variant="ghost" size="sm" onClick={() => router.back()}>
          <ArrowLeft className="h-4 w-4 mr-1" /> 返回
        </Button>
        <h1 className="text-xl font-bold ml-2">USDT 提现</h1>
      </div>

      {/* 余额信息 */}
      <Card className="p-5 mb-6">
        <div className="flex items-center mb-3">
          <Wallet className="h-5 w-5 text-blue-500 mr-2" />
          <span className="font-medium">我的余额</span>
        </div>
        <div className="grid grid-cols-3 gap-4 text-center">
          <div>
            <p className="text-2xl font-bold text-blue-600">
              {parseFloat(balance?.available_balance || '0').toFixed(2)}
            </p>
            <p className="text-xs text-gray-500">可提现 (USDT)</p>
          </div>
          <div>
            <p className="text-lg font-semibold text-orange-500">
              {parseFloat(balance?.locked_in_orders || '0').toFixed(2)}
            </p>
            <p className="text-xs text-gray-500">订单锁定</p>
          </div>
          <div>
            <p className="text-lg font-semibold">
              {parseFloat(balance?.total_deposit || '0').toFixed(2)}
            </p>
            <p className="text-xs text-gray-500">总保证金</p>
          </div>
        </div>
      </Card>

      {/* 提现表单 */}
      <Card className="p-5">
        <div className="space-y-4">
          <div>
            <Label>TRON 收款地址</Label>
            <Input
              placeholder="T 开头的 TRON 钱包地址"
              value={toAddress}
              onChange={(e) => setToAddress(e.target.value)}
              className="mt-1 font-mono"
            />
          </div>

          <div>
            <div className="flex justify-between">
              <Label>提现金额 (USDT)</Label>
              <button
                className="text-xs text-blue-500 hover:underline"
                onClick={() => setAmount(balance?.available_balance || '0')}
              >
                全部提现
              </button>
            </div>
            <Input
              type="text"
              inputMode="decimal"
              placeholder={`最小 ${balance?.min_amount || '2'} USDT`}
              value={amount}
              onChange={(e) => {
                const v = e.target.value;
                if (v === '' || /^\d*\.?\d*$/.test(v)) setAmount(v);
              }}
              className="mt-1"
            />
          </div>

          {/* 费用明细 */}
          {amount && parseFloat(amount) > 0 && (
            <div className="bg-gray-50 dark:bg-gray-800 rounded-lg p-3 text-sm space-y-1">
              <div className="flex justify-between">
                <span className="text-gray-500">提现金额</span>
                <span>{parseFloat(amount).toFixed(2)} USDT</span>
              </div>
              <div className="flex justify-between">
                <span className="text-gray-500">手续费</span>
                <span className="text-orange-500">-{balance?.fee || '1'} USDT</span>
              </div>
              <div className="flex justify-between font-bold border-t pt-1">
                <span>实际到账</span>
                <span className="text-green-600">{actualAmount.toFixed(2)} USDT</span>
              </div>
            </div>
          )}

          <div>
            <Label>交易密码</Label>
            <Input
              type="password"
              placeholder="6 位数字交易密码"
              maxLength={6}
              value={tradePassword}
              onChange={(e) => setTradePassword(e.target.value)}
              className="mt-1"
            />
          </div>

          <div>
            <Label>短信验证码</Label>
            <div className="flex gap-2 mt-1">
              <Input
                placeholder="6 位验证码"
                maxLength={6}
                value={smsCode}
                onChange={(e) => setSmsCode(e.target.value)}
              />
              <Button
                variant="outline"
                onClick={sendSms}
                disabled={smsCountdown > 0 || smsSending}
                className="whitespace-nowrap"
              >
                {smsSending ? <Loader2 className="animate-spin h-4 w-4" /> : smsCountdown > 0 ? `${smsCountdown}s` : '获取验证码'}
              </Button>
            </div>
          </div>

          <Alert>
            <AlertCircle className="h-4 w-4" />
            <AlertDescription>
              提现申请提交后需平台审核，审核通过后 USDT 将自动转入您的地址。请确认收款地址正确，转出后无法撤回。
            </AlertDescription>
          </Alert>

          <Button
            className="w-full"
            size="lg"
            onClick={handleSubmit}
            disabled={submitting}
          >
            {submitting ? <Loader2 className="animate-spin h-4 w-4 mr-2" /> : null}
            提交提现申请
          </Button>
        </div>
      </Card>
    </div>
  );
}
