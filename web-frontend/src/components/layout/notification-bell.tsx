'use client';

import { useEffect, useState } from 'react';
import { useRouter } from 'next/navigation';
import { Bell } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger,
  DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import { useNotificationStore } from '@/stores/notification';
import api from '@/lib/api';
import { useQuery } from '@tanstack/react-query';

interface Notification {
  id: number;
  type: 'message' | 'ticket';
  title: string;
  content: string;
  createdAt: string;
  isRead: boolean;
}

export function NotificationBell() {
  const router = useRouter();
  const { unreadCount, setUnreadCount } = useNotificationStore();
  const [open, setOpen] = useState(false);

  // 获取未读消息数量
  const { data: unreadData } = useQuery({
    queryKey: ['unread-count'],
    queryFn: async () => {
      const res = await api.get('/escrow/customer-service/unread-count');
      return res.data;
    },
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    staleTime: 30_000,
  });

  useEffect(() => {
    if (unreadData?.unreadCount !== undefined) {
      setUnreadCount(unreadData.unreadCount);
    }
  }, [unreadData, setUnreadCount]);

  // 模拟通知列表（实际应该从后端获取）
  const notifications: Notification[] = unreadCount > 0 ? [
    {
      id: 1,
      type: 'message',
      title: '客服消息',
      content: `您有 ${unreadCount} 条未读客服消息`,
      createdAt: new Date().toISOString(),
      isRead: false,
    },
  ] : [];

  const handleNotificationClick = (notification: Notification) => {
    setOpen(false);
    if (notification.type === 'message') {
      router.push('/profile/customer-service');
    } else if (notification.type === 'ticket') {
      router.push('/profile/tickets');
    }
  };

  const handleViewAll = () => {
    setOpen(false);
    router.push('/profile/customer-service');
  };

  return (
    <DropdownMenu open={open} onOpenChange={setOpen}>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="icon" className="relative">
          <Bell className="w-5 h-5" />
          {unreadCount > 0 && (
            <>
              <span className="absolute top-1 right-1 w-2 h-2 bg-destructive rounded-full animate-pulse"></span>
              {unreadCount > 0 && (
                <span className="absolute -top-1 -right-1 min-w-[18px] h-[18px] bg-destructive text-white text-[10px] font-bold rounded-full flex items-center justify-center px-1">
                  {unreadCount > 99 ? '99+' : unreadCount}
                </span>
              )}
            </>
          )}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end" className="w-80">
        <div className="px-4 py-3 border-b">
          <h3 className="font-semibold">通知</h3>
          {unreadCount > 0 && (
            <p className="text-xs text-muted-foreground mt-1">
              您有 {unreadCount} 条未读消息
            </p>
          )}
        </div>
        
        <div className="max-h-[400px] overflow-y-auto">
          {notifications.length > 0 ? (
            notifications.map((notification) => (
              <DropdownMenuItem
                key={notification.id}
                className="px-4 py-3 cursor-pointer hover:bg-secondary"
                onClick={() => handleNotificationClick(notification)}
              >
                <div className="flex flex-col gap-1 w-full">
                  <div className="flex items-center justify-between">
                    <span className="font-medium text-sm">{notification.title}</span>
                    {!notification.isRead && (
                      <span className="w-2 h-2 bg-primary rounded-full"></span>
                    )}
                  </div>
                  <p className="text-xs text-muted-foreground line-clamp-2">
                    {notification.content}
                  </p>
                  <span className="text-xs text-muted-foreground">
                    {new Date(notification.createdAt).toLocaleString('zh-CN')}
                  </span>
                </div>
              </DropdownMenuItem>
            ))
          ) : (
            <div className="px-4 py-8 text-center text-muted-foreground text-sm">
              暂无新通知
            </div>
          )}
        </div>

        {notifications.length > 0 && (
          <>
            <DropdownMenuSeparator />
            <DropdownMenuItem
              className="px-4 py-2 text-center text-primary cursor-pointer justify-center"
              onClick={handleViewAll}
            >
              查看全部消息
            </DropdownMenuItem>
          </>
        )}
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
