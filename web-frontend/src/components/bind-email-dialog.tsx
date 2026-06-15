'use client';

import { useState, useEffect } from 'react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useToast } from '@/components/ui/use-toast';
import api from '@/lib/api';
import { Mail } from 'lucide-react';

interface BindEmailDialogProps {
  open: boolean;
  onClose: () => void;
  onSuccess: () => void;
}

export function BindEmailDialog({ open, onClose, onSuccess }: BindEmailDialogProps) {
  const { toast } = useToast();
  const [email, setEmail] = useState('');
  const [code, setCode] = useState('');
  const [countdown, setCountdown] = useState(0);
  const [sending, setSending] = useState(false);
  const [binding, setBinding] = useState(false);

  useEffect(() => {
    if (countdown > 0) {
      const timer = setTimeout(() => setCountdown(countdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [countdown]);

  const handleSendCode = async () => {
    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      toast({ variant: 'destructive', title: '请输入有效的邮箱地址' });
      return;
    }
    setSending(true);
    try {
      await api.post('/user/sendBindEmailCode', { email });
      toast({ title: '验证码已发送到您的邮箱' });
      setCountdown(60);
    } catch (error: any) {
      toast({ variant: 'destructive', title: '发送失败', description: error?.response?.data?.message || error?.message || '请稍后重试' });
    } finally {
      setSending(false);
    }
  };

  const handleBind = async () => {
    if (!email || !code) {
      toast({ variant: 'destructive', title: '请填写邮箱和验证码' });
      return;
    }
    setBinding(true);
    try {
      await api.post('/user/bindEmail', { email, email_code: code });
      toast({ title: '绑定成功', description: '邮箱已绑定' });
      setEmail('');
      setCode('');
      onSuccess();
      onClose();
    } catch (error: any) {
      toast({ variant: 'destructive', title: '绑定失败', description: error?.response?.data?.message || error?.message || '请稍后重试' });
    } finally {
      setBinding(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(v) => !v && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <Mail className="h-5 w-5" />
            绑定邮箱
          </DialogTitle>
          <DialogDescription>
            为了保障您的账户安全，修改密码、交易密码等操作需要邮箱验证。请先绑定您的邮箱。
          </DialogDescription>
        </DialogHeader>
        <div className="space-y-4 mt-2">
          <div>
            <Label htmlFor="bind-email">邮箱地址</Label>
            <Input
              id="bind-email"
              type="email"
              placeholder="请输入邮箱地址"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
            />
          </div>
          <div className="flex gap-3">
            <div className="flex-1">
              <Label htmlFor="bind-code">验证码</Label>
              <Input
                id="bind-code"
                type="text"
                placeholder="请输入验证码"
                maxLength={6}
                value={code}
                onChange={(e) => setCode(e.target.value)}
              />
            </div>
            <Button
              variant="secondary"
              className="mt-auto"
              disabled={countdown > 0 || sending}
              onClick={handleSendCode}
            >
              {countdown > 0 ? `${countdown}s` : sending ? '发送中...' : '发送验证码'}
            </Button>
          </div>
          <Button className="w-full" disabled={binding || !email || !code} onClick={handleBind}>
            {binding ? '绑定中...' : '确认绑定'}
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  );
}
