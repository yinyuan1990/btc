'use client';

import { useState, useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Button } from '@/components/ui/button';
import { Toaster } from '@/components/ui/toaster';
import { usePasswordLogin } from '@/hooks/api';
import { useToast } from '@/components/ui/use-toast';
import { useMutation } from '@tanstack/react-query';
import api from '@/lib/api';
import './login.css';

const passwordLoginSchema = z.object({
  account: z.string().min(1, '请输入邮箱'),
  password: z.string().min(8, '密码至少8位').max(16, '密码最多16位'),
});

const resetSchema = z.object({
  account: z.string().min(1, '请输入邮箱').regex(/^[^\s@]+@[^\s@]+\.[^\s@]+$/, '请输入有效的邮箱地址'),
  code: z.string().length(6, '验证码为6位数字'),
  password: z.string().min(8, '密码至少8位').max(16, '密码最多16位'),
  passwordConfirm: z.string().min(8, '请再次输入密码'),
}).refine((data) => data.password === data.passwordConfirm, {
  message: '两次密码不一致',
  path: ['passwordConfirm'],
});

type PasswordLoginForm = z.infer<typeof passwordLoginSchema>;
type ResetForm = z.infer<typeof resetSchema>;

export default function LoginPage() {
  const router = useRouter();
  const [resetCountdown, setResetCountdown] = useState(0);
  const [showPassword, setShowPassword] = useState(false);
  const [showResetPassword, setShowResetPassword] = useState(false);
  const [showResetNewPwd, setShowResetNewPwd] = useState(false);
  const [pageView, setPageView] = useState<'login' | 'reset'>('login');
  const { toast } = useToast();

  const passwordForm = useForm<PasswordLoginForm>({ resolver: zodResolver(passwordLoginSchema) });
  const resetForm = useForm<ResetForm>({ resolver: zodResolver(resetSchema) });

  const resetAccount = resetForm.watch('account');
  const passwordLogin = usePasswordLogin();

  const sendResetCode = useMutation({
    mutationFn: async (account: string) => {
      return api.post('/auth/reset-password/send-code', { email: account, reset_type: 'email' });
    },
  });

  const resetPassword = useMutation({
    mutationFn: async (data: { account: string; code: string; password: string; password_confirmation: string }) => {
      return api.post('/auth/reset-password', { email: data.account, code: data.code, password: data.password, password_confirmation: data.password_confirmation, reset_type: 'email' });
    },
  });

  useEffect(() => {
    if (resetCountdown > 0) {
      const timer = setTimeout(() => setResetCountdown(resetCountdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [resetCountdown]);

  const handleSendResetCode = async () => {
    if (!resetAccount) {
      toast({ variant: 'destructive', title: '请输入邮箱' });
      return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(resetAccount)) {
      toast({ variant: 'destructive', title: '请输入有效的邮箱地址' });
      return;
    }
    try {
      await sendResetCode.mutateAsync(resetAccount);
      setResetCountdown(60);
      toast({ title: '验证码已发送' });
    } catch (error: any) {
      toast({ variant: 'destructive', title: '发送失败', description: error?.response?.data?.message || '请稍后重试' });
    }
  };

  const onPasswordSubmit = async (data: PasswordLoginForm) => {
    try {
      const res = await passwordLogin.mutateAsync({ account: data.account, password: data.password });
      const user = (res as any)?.data?.user || (res as any)?.user;
      if (user?.isMerchant) {
        router.push('/merchant/listing');
      } else {
        router.push('/c2c');
      }
    } catch (error: any) {
      toast({ variant: 'destructive', title: '登录失败', description: error?.response?.data?.message || error?.message || '用户名或密码错误' });
    }
  };

  const onResetSubmit = async (data: ResetForm) => {
    try {
      await resetPassword.mutateAsync({
        account: data.account,
        code: data.code,
        password: data.password,
        password_confirmation: data.passwordConfirm,
      });
      toast({ title: '密码重置成功', description: '请使用新密码登录' });
      resetForm.reset();
      setPageView('login');
    } catch (error: any) {
      toast({ variant: 'destructive', title: '重置失败', description: error?.response?.data?.message || '请稍后重试' });
    }
  };

  const EyeIcon = ({ show }: { show: boolean }) => show ? (
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
  ) : (
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
  );

  return (
    <div className="min-h-screen bg-background flex flex-col items-center justify-center p-6">
      <div className="w-full max-w-sm">
        <div className="text-center mb-10">
          <img src="/logo.png" alt="LONGLINKS" className="w-20 h-20 mx-auto mb-3 rounded-2xl" />
          <p className="text-muted-foreground text-sm">安全、高效、便捷的C2C交易系统</p>
        </div>

        {pageView === 'login' ? (
          <form onSubmit={passwordForm.handleSubmit(onPasswordSubmit)} className="space-y-4">
            <div>
              <input {...passwordForm.register('account')} type="text" placeholder="请输入邮箱" className="dark-input-force" />
              {passwordForm.formState.errors.account && <p className="text-destructive text-xs mt-1">{passwordForm.formState.errors.account.message}</p>}
            </div>
            <div className="relative">
              <input {...passwordForm.register('password')} type={showPassword ? 'text' : 'password'} placeholder="请输入密码（8-16位）" maxLength={16} className="dark-input-force" />
              <button type="button" onClick={() => setShowPassword(!showPassword)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}><EyeIcon show={showPassword} /></button>
              {passwordForm.formState.errors.password && <p className="text-destructive text-xs mt-1">{passwordForm.formState.errors.password.message}</p>}
            </div>
            <Button type="submit" className="w-full h-12 text-base" disabled={passwordLogin.isPending}>
              {passwordLogin.isPending ? '登录中...' : '登录'}
            </Button>
            <div className="flex justify-between">
              <button type="button" className="text-sm text-primary hover:underline" onClick={() => router.push('/register')}>还没有账号？立即注册</button>
              <button type="button" className="text-sm text-muted-foreground hover:text-primary hover:underline" onClick={() => setPageView('reset')}>忘记密码？</button>
            </div>
          </form>
        ) : (
          <div>
            <h2 className="text-xl font-semibold text-center mb-6">重置密码</h2>
            <form onSubmit={resetForm.handleSubmit(onResetSubmit)} className="space-y-4">
              <div>
                <input {...resetForm.register('account')} type="email" placeholder="请输入邮箱" className="dark-input-force" />
                {resetForm.formState.errors.account && <p className="text-destructive text-xs mt-1">{resetForm.formState.errors.account.message}</p>}
              </div>
              <div className="flex gap-3">
                <div className="flex-1">
                  <input {...resetForm.register('code')} type="text" placeholder="请输入验证码" maxLength={6} className="dark-input-force" />
                  {resetForm.formState.errors.code && <p className="text-destructive text-xs mt-1">{resetForm.formState.errors.code.message}</p>}
                </div>
                <Button type="button" variant="secondary" className="h-12 px-4 whitespace-nowrap" disabled={resetCountdown > 0 || sendResetCode.isPending} onClick={handleSendResetCode}>
                  {resetCountdown > 0 ? `${resetCountdown}s` : '获取验证码'}
                </Button>
              </div>
              <div className="relative">
                <input {...resetForm.register('password')} type={showResetPassword ? 'text' : 'password'} placeholder="请输入新密码（8-16位）" maxLength={16} className="dark-input-force" />
                <button type="button" onClick={() => setShowResetPassword(!showResetPassword)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}><EyeIcon show={showResetPassword} /></button>
                {resetForm.formState.errors.password && <p className="text-destructive text-xs mt-1">{resetForm.formState.errors.password.message}</p>}
              </div>
              <div className="relative">
                <input {...resetForm.register('passwordConfirm')} type={showResetNewPwd ? 'text' : 'password'} placeholder="请再次输入新密码" maxLength={16} className="dark-input-force" />
                <button type="button" onClick={() => setShowResetNewPwd(!showResetNewPwd)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}><EyeIcon show={showResetNewPwd} /></button>
                {resetForm.formState.errors.passwordConfirm && <p className="text-destructive text-xs mt-1">{resetForm.formState.errors.passwordConfirm.message}</p>}
              </div>
              <Button type="submit" className="w-full h-12 text-base" disabled={resetPassword.isPending}>
                {resetPassword.isPending ? '重置中...' : '重置密码'}
              </Button>
              <div className="text-center">
                <button type="button" className="text-sm text-primary hover:underline" onClick={() => { setPageView('login'); resetForm.reset(); }}>返回登录</button>
              </div>
            </form>
          </div>
        )}

        <p className="text-center text-muted-foreground text-xs mt-8">
          登录即表示同意
          <a href="/user-agreement.html" target="_blank" className="text-primary hover:underline">《用户协议》</a>
          和
          <a href="/privacy.html" target="_blank" className="text-primary hover:underline">《隐私政策》</a>
        </p>
      </div>
      <Toaster />
    </div>
  );
}
