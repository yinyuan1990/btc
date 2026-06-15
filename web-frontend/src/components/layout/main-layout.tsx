'use client';

import { useState, useEffect } from 'react';
import { useIsMobile } from '@/hooks/use-media-query';
import { Sidebar } from './sidebar';
import { TopBar } from './top-bar';
import { BottomNav } from './bottom-nav';
import { useUserStore } from '@/stores/user';
import { useAuthStore } from '@/stores/auth';
import { CustomerServiceButton } from '@/components/chat/customer-service-button';
import { BindEmailDialog } from '@/components/bind-email-dialog';
import { useCurrentUser } from '@/hooks/api/use-auth';

function FrozenBanner() {
  const user = useUserStore((s) => s.user);
  if (!user?.is_frozen) return null;

  const until = user.freeze_until
    ? new Date(user.freeze_until).toLocaleString('zh-CN')
    : '';

  return (
    <div className="bg-red-600 text-white text-center py-2 px-4 text-sm font-medium">
      <span>⚠ 账号已被冻结，仅可查看数据，无法操作</span>
      {user.freeze_reason && <span className="ml-2">（{user.freeze_reason}）</span>}
      {until && <span className="ml-2">解冻时间：{until}</span>}
    </div>
  );
}

interface MainLayoutProps {
  children: React.ReactNode;
}

export function MainLayout({ children }: MainLayoutProps) {
  const isMobile = useIsMobile();
  const role = useUserStore((s) => s.role);
  const user = useUserStore((s) => s.user);
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const { refetch: refetchUser } = useCurrentUser();
  const [showBindEmail, setShowBindEmail] = useState(false);

  useEffect(() => {
    if (!isAuthenticated || !user) return;
    // 手机注册用户没有邮箱 → 自动弹绑定弹框（每次会话只弹一次）
    if (user.phone && !user.email) {
      const dismissed = sessionStorage.getItem('bind_email_dismissed');
      if (!dismissed) {
        const timer = setTimeout(() => setShowBindEmail(true), 1500);
        return () => clearTimeout(timer);
      }
    }
  }, [isAuthenticated, user?.phone, user?.email]);

  const handleBindClose = () => {
    setShowBindEmail(false);
    sessionStorage.setItem('bind_email_dismissed', '1');
  };

  if (isMobile) {
    return (
      <div className="min-h-screen bg-background pb-16 overflow-x-hidden">
        <FrozenBanner />
        <TopBar />
        <main className="p-4 overflow-x-hidden">{children}</main>
        <BottomNav role={role} />
        <CustomerServiceButton />
        <BindEmailDialog open={showBindEmail} onClose={handleBindClose} onSuccess={() => refetchUser()} />
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-background flex flex-col">
      <FrozenBanner />
      <TopBar />
      <div className="flex flex-1 overflow-hidden">
        <Sidebar role={role} />
        <main className="flex-1 ml-60 p-6 overflow-auto w-full">{children}</main>
      </div>
      <CustomerServiceButton />
      <BindEmailDialog open={showBindEmail} onClose={handleBindClose} onSuccess={() => refetchUser()} />
    </div>
  );
}
