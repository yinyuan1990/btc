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
import { useToast } from '@/components/ui/use-toast';
import { Shield, Lock, Key, Eye, EyeOff, Mail } from 'lucide-react';
import api from '@/lib/api';
import { useMutation } from '@tanstack/react-query';
import { useUserStore } from '@/stores/user';
import { BindEmailDialog } from '@/components/bind-email-dialog';
import { useCurrentUser } from '@/hooks/api/use-auth';

const passwordSchema = z.object({
  newPassword: z.string().min(8, '密码至少8位').max(16, '密码最多16位'),
  confirmPassword: z.string().min(8, '密码至少8位'),
  verifyCode: z.string().length(6, '验证码为6位数字'),
}).refine((data) => data.newPassword === data.confirmPassword, {
  message: '两次密码不一致',
  path: ['confirmPassword'],
});

const tradePwdSchema = z.object({
  tradePassword: z.string().length(6, '交易密码必须6位数字').regex(/^\d+$/, '交易密码只能是数字'),
  confirmTradePassword: z.string().length(6, '交易密码必须6位数字'),
  verifyCode: z.string().min(1, '请输入验证码'),
}).refine((data) => data.tradePassword === data.confirmTradePassword, {
  message: '两次密码不一致',
  path: ['confirmTradePassword'],
});

type PasswordForm = z.infer<typeof passwordSchema>;
type TradePwdForm = z.infer<typeof tradePwdSchema>;

export default function SecurityPage() {
  const { toast } = useToast();
  const user = useUserStore((s) => s.user);
  const { refetch: refetchUser } = useCurrentUser();
  const [activeSection, setActiveSection] = useState<'password' | 'trade'>('password');
  const [showNewPwd, setShowNewPwd] = useState(false);
  const [showConfirmPwd, setShowConfirmPwd] = useState(false);
  const [showTradePwd, setShowTradePwd] = useState(false);
  const [showConfirmTradePwd, setShowConfirmTradePwd] = useState(false);
  const [showBindEmail, setShowBindEmail] = useState(false);

  const {
    register: registerPwd,
    handleSubmit: handleSubmitPwd,
    formState: { errors: errorsPwd },
    reset: resetPwd,
  } = useForm<PasswordForm>({ resolver: zodResolver(passwordSchema) });

  const {
    register: registerTrade,
    handleSubmit: handleSubmitTrade,
    formState: { errors: errorsTrade },
    reset: resetTrade,
  } = useForm<TradePwdForm>({ resolver: zodResolver(tradePwdSchema) });

  const changePasswordMutation = useMutation({
    mutationFn: async (data: PasswordForm) => {
      return api.post('/user/updatePassword', {
        password: data.newPassword,
        password_confirmation: data.confirmPassword,
        email_code: data.verifyCode,
      });
    },
    onSuccess: () => {
      toast({ title: '修改成功', description: '登录密码已更新' });
      resetPwd();
      setPwdSmsCountdown(0);
    },
    onError: (error: any) => {
      toast({ title: '修改失败', description: error.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const [pwdSmsCountdown, setPwdSmsCountdown] = useState(0);
  const [smsCodeCountdown, setSmsCodeCountdown] = useState(0);

  const sendPwdCodeMutation = useMutation({
    mutationFn: async () => {
      return api.post('/user/getCode', { type: 2 });
    },
    onSuccess: () => {
      toast({ title: '发送成功', description: '邮箱验证码已发送' });
      setPwdSmsCountdown(60);
      const timer = setInterval(() => {
        setPwdSmsCountdown((prev) => {
          if (prev <= 1) { clearInterval(timer); return 0; }
          return prev - 1;
        });
      }, 1000);
    },
    onError: (error: any) => {
      toast({ title: '发送失败', description: error.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const sendCodeMutation = useMutation({
    mutationFn: async () => {
      return api.post('/user/getCode', { type: 2 });
    },
    onSuccess: () => {
      toast({ title: '发送成功', description: '邮箱验证码已发送' });
      setSmsCodeCountdown(60);
      const timer = setInterval(() => {
        setSmsCodeCountdown((prev) => {
          if (prev <= 1) { clearInterval(timer); return 0; }
          return prev - 1;
        });
      }, 1000);
    },
    onError: (error: any) => {
      toast({ title: '发送失败', description: error.message || '请稍后重试', variant: 'destructive' });
    },
  });

  const setTradePwdMutation = useMutation({
    mutationFn: async (data: TradePwdForm) => {
      return api.post('/user/setOrResetPaypwd', {
        payword: data.tradePassword,
        payword_confirmation: data.confirmTradePassword,
        email_code: data.verifyCode,
      });
    },
    onSuccess: () => {
      toast({ title: '设置成功', description: '交易密码已设置' });
      resetTrade();
      setSmsCodeCountdown(0);
    },
    onError: (error: any) => {
      toast({ title: '设置失败', description: error.message || '请稍后重试', variant: 'destructive' });
    },
  });

  return (
    <div>
      <Header title="安全设置" />

      <div className="p-4 space-y-4">
        <div className="grid grid-cols-2 gap-3">
          <Button variant={activeSection === 'password' ? 'default' : 'outline'} onClick={() => setActiveSection('password')} className="h-auto py-4">
            <div className="flex flex-col items-center gap-2"><Lock className="w-6 h-6" /><span>登录密码</span></div>
          </Button>
          <Button variant={activeSection === 'trade' ? 'default' : 'outline'} onClick={() => setActiveSection('trade')} className="h-auto py-4">
            <div className="flex flex-col items-center gap-2"><Key className="w-6 h-6" /><span>交易密码</span></div>
          </Button>
        </div>

        {activeSection === 'password' && (
          <Card>
            <CardHeader><CardTitle className="flex items-center gap-2"><Lock className="w-5 h-5" /> 修改登录密码</CardTitle></CardHeader>
            <CardContent>
              <form onSubmit={handleSubmitPwd((data) => changePasswordMutation.mutate(data))} className="space-y-4">
                <div>
                  <Label htmlFor="newPassword">新密码</Label>
                  <div className="relative">
                    <Input id="newPassword" type={showNewPwd ? 'text' : 'password'} placeholder="请输入新密码（8-16位）" maxLength={16} className="pr-10" {...registerPwd('newPassword')} />
                    <button type="button" onClick={() => setShowNewPwd(!showNewPwd)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                      {showNewPwd ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
                    </button>
                  </div>
                  {errorsPwd.newPassword && <p className="text-sm text-red-600 mt-1">{errorsPwd.newPassword.message}</p>}
                </div>

                <div>
                  <Label htmlFor="confirmPassword">确认新密码</Label>
                  <div className="relative">
                    <Input id="confirmPassword" type={showConfirmPwd ? 'text' : 'password'} placeholder="请再次输入新密码" maxLength={16} className="pr-10" {...registerPwd('confirmPassword')} />
                    <button type="button" onClick={() => setShowConfirmPwd(!showConfirmPwd)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                      {showConfirmPwd ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
                    </button>
                  </div>
                  {errorsPwd.confirmPassword && <p className="text-sm text-red-600 mt-1">{errorsPwd.confirmPassword.message}</p>}
                </div>

                <div>
                  <Label>邮箱验证码</Label>
                  <div className="flex gap-2 mt-1">
                    <Input type="text" maxLength={6} placeholder="请输入邮箱验证码" {...registerPwd('verifyCode')} />
                    <Button type="button" variant="outline" disabled={pwdSmsCountdown > 0 || sendPwdCodeMutation.isPending} onClick={() => {
                      if (!user?.email) { setShowBindEmail(true); return; }
                      sendPwdCodeMutation.mutate();
                    }}>
                      {pwdSmsCountdown > 0 ? `${pwdSmsCountdown}秒` : '发送验证码'}
                    </Button>
                  </div>
                  {errorsPwd.verifyCode && <p className="text-sm text-red-600 mt-1">{errorsPwd.verifyCode.message}</p>}
                </div>

                <Button type="submit" className="w-full" disabled={changePasswordMutation.isPending}>
                  {changePasswordMutation.isPending ? '修改中...' : '确认修改'}
                </Button>
              </form>
            </CardContent>
          </Card>
        )}

        {activeSection === 'trade' && (
          <Card>
            <CardHeader><CardTitle className="flex items-center gap-2"><Key className="w-5 h-5" /> 设置交易密码</CardTitle></CardHeader>
            <CardContent>
              <div className="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4">
                <div className="flex items-start gap-2">
                  <Shield className="w-5 h-5 text-blue-600 mt-0.5" />
                  <div className="text-sm text-blue-800">
                    <p className="font-semibold mb-1">交易密码用途：</p>
                    <ul className="list-disc list-inside space-y-1">
                      <li>提现USDT/CNY时需要验证</li>
                      <li>修改重要信息时需要验证</li>
                      <li>必须是6位纯数字</li>
                    </ul>
                  </div>
                </div>
              </div>

              <form onSubmit={handleSubmitTrade((data) => setTradePwdMutation.mutate(data))} className="space-y-4">
                <div>
                  <Label htmlFor="tradePassword">交易密码</Label>
                  <div className="relative">
                    <Input id="tradePassword" type={showTradePwd ? 'text' : 'password'} inputMode="numeric" maxLength={6} placeholder="请输入6位数字密码" className="pr-10" {...registerTrade('tradePassword')} />
                    <button type="button" onClick={() => setShowTradePwd(!showTradePwd)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                      {showTradePwd ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
                    </button>
                  </div>
                  {errorsTrade.tradePassword && <p className="text-sm text-red-600 mt-1">{errorsTrade.tradePassword.message}</p>}
                </div>

                <div>
                  <Label htmlFor="confirmTradePassword">确认交易密码</Label>
                  <div className="relative">
                    <Input id="confirmTradePassword" type={showConfirmTradePwd ? 'text' : 'password'} inputMode="numeric" maxLength={6} placeholder="请再次输入交易密码" className="pr-10" {...registerTrade('confirmTradePassword')} />
                    <button type="button" onClick={() => setShowConfirmTradePwd(!showConfirmTradePwd)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                      {showConfirmTradePwd ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
                    </button>
                  </div>
                  {errorsTrade.confirmTradePassword && <p className="text-sm text-red-600 mt-1">{errorsTrade.confirmTradePassword.message}</p>}
                </div>

                <div>
                  <Label>邮箱验证码</Label>
                  <div className="flex gap-2 mt-1">
                    <Input type="text" maxLength={6} placeholder="请输入邮箱验证码" {...registerTrade('verifyCode')} />
                    <Button type="button" variant="outline" disabled={smsCodeCountdown > 0 || sendCodeMutation.isPending} onClick={() => {
                      if (!user?.email) { setShowBindEmail(true); return; }
                      sendCodeMutation.mutate();
                    }}>
                      {smsCodeCountdown > 0 ? `${smsCodeCountdown}秒` : '发送验证码'}
                    </Button>
                  </div>
                  {errorsTrade.verifyCode && <p className="text-sm text-red-600 mt-1">{errorsTrade.verifyCode.message}</p>}
                </div>

                <Button type="submit" className="w-full" disabled={setTradePwdMutation.isPending}>
                  {setTradePwdMutation.isPending ? '设置中...' : '确认设置'}
                </Button>
              </form>
            </CardContent>
          </Card>
        )}
      </div>

      <BindEmailDialog
        open={showBindEmail}
        onClose={() => setShowBindEmail(false)}
        onSuccess={() => refetchUser()}
      />
    </div>
  );
}
