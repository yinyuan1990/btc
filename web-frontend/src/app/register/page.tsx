'use client';

import { useState, useEffect, Suspense } from 'react';
import { useRouter, useSearchParams } from 'next/navigation';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useRegister, useSendEmailCode } from '@/hooks/api';
import { useAuthStore } from '@/stores/auth';
import { ArrowLeft, Eye, EyeOff } from 'lucide-react';
import { useToast } from '@/components/ui/use-toast';

const registerSchema = z.object({
  email: z.string().email('请输入正确的邮箱地址'),
  code: z.string().length(6, '验证码为6位数字'),
  password: z.string().min(8, '密码至少8位').max(16, '密码最多16位'),
  password_confirmation: z.string(),
  payword: z.string().length(6, '支付密码为6位数字').regex(/^\d+$/, '支付密码只能是数字'),
  invite_code: z.string().min(1, '请输入邀请码'),
}).refine((data) => data.password === data.password_confirmation, {
  message: '两次密码输入不一致',
  path: ['password_confirmation'],
});

type RegisterForm = z.infer<typeof registerSchema>;

export default function RegisterPage() {
  return (
    <Suspense>
      <RegisterFormContent />
    </Suspense>
  );
}

function RegisterFormContent() {
  const router = useRouter();
  const searchParams = useSearchParams();
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const [countdown, setCountdown] = useState(0);
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [showPayword, setShowPayword] = useState(false);
  const { toast } = useToast();

  const refCode = searchParams.get('ref') || '';

  const form = useForm<RegisterForm>({
    resolver: zodResolver(registerSchema),
    defaultValues: { invite_code: refCode },
  });

  const email = form.watch('email');
  const sendEmail = useSendEmailCode();
  const register = useRegister();

  useEffect(() => {
    if (refCode) form.setValue('invite_code', refCode);
  }, [refCode, form]);

  useEffect(() => {
    if (isAuthenticated) router.replace('/');
  }, [isAuthenticated, router]);

  useEffect(() => {
    if (countdown > 0) {
      const timer = setTimeout(() => setCountdown(countdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [countdown]);

  const handleSendCode = async () => {
    if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      toast({ variant: 'destructive', title: '错误', description: '请输入正确的邮箱地址' });
      return;
    }
    try {
      await sendEmail.mutateAsync(email);
      setCountdown(60);
      toast({ title: '成功', description: '验证码已发送，请查收邮箱' });
    } catch (error: any) {
      toast({ variant: 'destructive', title: '发送失败', description: error?.message || '发送验证码失败' });
    }
  };

  const onSubmit = async (data: RegisterForm) => {
    try {
      await register.mutateAsync({
        type: 2,
        account: data.email,
        code: data.code,
        password: data.password,
        password_confirmation: data.password_confirmation,
        payword: data.payword,
        invite_code: data.invite_code,
      });
      toast({ title: '注册成功', description: '欢迎加入！' });
      router.replace('/');
    } catch (error: any) {
      toast({ variant: 'destructive', title: '注册失败', description: error?.message || '注册失败，请稍后重试' });
    }
  };

  return (
    <div className="min-h-screen bg-background flex flex-col p-6">
      <button
        onClick={() => router.back()}
        className="flex items-center gap-2 text-muted-foreground hover:text-foreground mb-6"
      >
        <ArrowLeft className="w-5 h-5" />
        <span>返回</span>
      </button>

      <div className="flex-1 flex flex-col items-center justify-center">
        <div className="w-full max-w-sm">
          <div className="text-center mb-10">
            <h1 className="text-3xl font-bold text-primary mb-2">注册账号</h1>
            <p className="text-muted-foreground text-sm">创建您的C2C快捷交易账号</p>
          </div>

          <form onSubmit={form.handleSubmit(onSubmit)} className="space-y-4">
            <div>
              <Input {...form.register('email')} type="email" placeholder="请输入邮箱地址" className="h-12" />
              {form.formState.errors.email && (
                <p className="text-destructive text-xs mt-1">{form.formState.errors.email.message}</p>
              )}
            </div>

            <div className="relative">
              <Input {...form.register('password')} type={showPassword ? 'text' : 'password'} placeholder="请设置密码（8-16位）" maxLength={16} className="h-12 pr-10" />
              <button type="button" onClick={() => setShowPassword(!showPassword)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                {showPassword ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
              </button>
              {form.formState.errors.password && <p className="text-destructive text-xs mt-1">{form.formState.errors.password.message}</p>}
            </div>

            <div className="relative">
              <Input {...form.register('password_confirmation')} type={showConfirmPassword ? 'text' : 'password'} placeholder="请再次输入密码" maxLength={16} className="h-12 pr-10" />
              <button type="button" onClick={() => setShowConfirmPassword(!showConfirmPassword)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                {showConfirmPassword ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
              </button>
              {form.formState.errors.password_confirmation && <p className="text-destructive text-xs mt-1">{form.formState.errors.password_confirmation.message}</p>}
            </div>

            <div className="relative">
              <Input {...form.register('payword')} type={showPayword ? 'text' : 'password'} inputMode="numeric" placeholder="请设置支付密码（6位数字）" maxLength={6} className="h-12 pr-10" />
              <button type="button" onClick={() => setShowPayword(!showPayword)} className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" tabIndex={-1}>
                {showPayword ? <EyeOff className="w-5 h-5" /> : <Eye className="w-5 h-5" />}
              </button>
              {form.formState.errors.payword && <p className="text-destructive text-xs mt-1">{form.formState.errors.payword.message}</p>}
            </div>

            <div>
              <Input {...form.register('invite_code')} type="text" placeholder="请输入邀请码" className="h-12" readOnly={!!refCode} />
              {form.formState.errors.invite_code && (
                <p className="text-destructive text-xs mt-1">{form.formState.errors.invite_code.message}</p>
              )}
              {refCode && <p className="text-xs text-green-600 mt-1">已通过邀请链接填入邀请码</p>}
            </div>

            <div className="flex gap-3">
              <div className="flex-1">
                <Input {...form.register('code')} type="text" placeholder="请输入邮箱验证码" maxLength={6} className="h-12" />
                {form.formState.errors.code && (
                  <p className="text-destructive text-xs mt-1">{form.formState.errors.code.message}</p>
                )}
              </div>
              <Button type="button" variant="secondary" className="h-12 px-4 whitespace-nowrap" disabled={countdown > 0 || sendEmail.isPending} onClick={handleSendCode}>
                {countdown > 0 ? `${countdown}s` : '获取验证码'}
              </Button>
            </div>

            <Button type="submit" className="w-full h-12 text-base" disabled={register.isPending}>
              {register.isPending ? '注册中...' : '立即注册'}
            </Button>
          </form>

          <div className="text-center mt-6">
            <p className="text-muted-foreground text-xs mb-3">
              注册即表示同意
              <a href="/user-agreement.html" target="_blank" className="text-primary hover:underline">《用户协议》</a>
              和
              <a href="/privacy.html" target="_blank" className="text-primary hover:underline">《隐私政策》</a>
            </p>
            <button type="button" className="text-sm text-primary hover:underline" onClick={() => router.push('/login')}>
              已有账号？立即登录
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
