'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { useAuthStore } from '@/stores/auth';
import { useCurrentUser } from '@/hooks/api';

interface AuthGuardProps {
  children: React.ReactNode;
}

export function AuthGuard({ children }: AuthGuardProps) {
  const router = useRouter();
  const [mounted, setMounted] = useState(false);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const token = useAuthStore((s) => s.token);
  const logout = useAuthStore((s) => s.logout);
  
  // 只在已认证时才调用 API（后台验证，不阻塞UI）
  const { error } = useCurrentUser();

  // 客户端挂载后立即检查
  useEffect(() => {
    setMounted(true);
  }, []);

  useEffect(() => {
    if (!mounted) return;

    // 检查本地是否有 token
    if (!token || !isAuthenticated) {
      console.log('[AuthGuard] 未登录，跳转到登录页');
      router.replace('/login');
      return;
    }

    // 如果 API 返回错误（token 无效），清除登录状态
    if (error) {
      console.log('[AuthGuard] Token 无效，清除登录状态');
      logout();
      router.replace('/login');
      return;
    }
  }, [mounted, token, isAuthenticated, error, router, logout]);

  // 服务端渲染时不显示内容
  if (!mounted) {
    return null;
  }

  // 未登录时不显示内容（会被重定向）
  if (!token || !isAuthenticated) {
    return null;
  }

  // 已登录，直接显示内容（乐观UI）
  return <>{children}</>;
}
