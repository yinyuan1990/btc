'use client';

import { useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { Settings, Power, User } from 'lucide-react';
import { useAuthStore } from '@/stores/auth';
import { useUserStore } from '@/stores/user';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { NotificationBell } from './notification-bell';
import { useNotificationWebSocket, requestNotificationPermission } from '@/hooks/use-notification-websocket';
import { AndroidBatteryGuide } from '@/components/android-battery-guide';

export function TopBar() {
  const router = useRouter();
  const logout = useAuthStore((s) => s.logout);
  const token = useAuthStore((s) => s.token);
  const user = useUserStore((s) => s.user);

  const wsUserId = user?.user_id || user?.id;
  useNotificationWebSocket(wsUserId, token);

  // 请求浏览器通知权限
  useEffect(() => {
    requestNotificationPermission();
  }, []);

  const handleLogout = () => {
    logout();
    router.replace('/login');
  };

  return (
    <>
    <AndroidBatteryGuide />
    <header className="h-16 bg-popover border-b border-border flex items-center justify-between px-6">
      {/* Logo */}
      <div className="flex items-center gap-4">
        <span className="text-xl font-bold text-primary">LongLinks</span>
      </div>

      {/* 右侧操作区 */}
      <div className="flex items-center gap-4">
        {/* 通知 */}
        <NotificationBell />

        {/* 用户菜单 */}
        <DropdownMenu>
          <DropdownMenuTrigger asChild>
            <button className="flex items-center gap-2 px-3 py-2 rounded-lg hover:bg-secondary transition-colors">
              <div className="w-8 h-8 rounded-full bg-primary/10 flex items-center justify-center">
                <User className="w-4 h-4 text-primary" />
              </div>
              <span className="text-sm font-medium">
                {user?.username || user?.phone || '用户'}
              </span>
            </button>
          </DropdownMenuTrigger>
          <DropdownMenuContent align="end" className="w-48">
            <div className="px-2 py-1.5 text-sm text-muted-foreground">
              <div className="font-medium text-foreground">
                {user?.username || '用户'}
              </div>
              <div className="text-xs">{user?.phone}</div>
            </div>
            <DropdownMenuSeparator />
            <DropdownMenuItem onClick={() => router.push('/profile')}>
              <Settings className="w-4 h-4 mr-2" />
              个人设置
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem onClick={handleLogout} className="text-destructive">
              <Power className="w-4 h-4 mr-2" />
              退出登录
            </DropdownMenuItem>
          </DropdownMenuContent>
        </DropdownMenu>
      </div>
    </header>
    </>
  );
}
