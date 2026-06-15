'use client';

import { useEffect, useCallback } from 'react';
import { useRouter } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { useNotificationStore } from '@/stores/notification';
import { useToast } from '@/components/ui/use-toast';
import { getEcho } from '@/lib/echo';

const ORDER_STATUS_TEXT: Record<number, string> = {
  0: '待匹配',
  1: '已锁定',
  2: '已付款',
  3: '已完成',
  4: '已取消',
  5: '仲裁中',
};

const ORDER_ACTION_MESSAGE: Record<string, { title: string; desc: (d: any) => string }> = {
  locked: {
    title: '订单已锁定',
    desc: (d) => `订单 ${d.order_no} 已匹配锁定，金额 ${d.usdt_amount} USDT`,
  },
  paid: {
    title: '买家已付款',
    desc: (d) => `订单 ${d.order_no} 买家已确认付款，请核实后释放USDT`,
  },
  completed: {
    title: '订单已完成',
    desc: (d) => `订单 ${d.order_no} 已完成，${d.usdt_amount} USDT 已释放`,
  },
  cancelled: {
    title: '订单已取消',
    desc: (d) => `订单 ${d.order_no} 已取消，冻结资产已退还`,
  },
  arbitrating: {
    title: '订单进入仲裁',
    desc: (d) => `订单 ${d.order_no} 已进入仲裁，客服将尽快处理`,
  },
};

export function useNotificationWebSocket(userId: number | undefined, token: string | null) {
  const queryClient = useQueryClient();
  const { incrementUnreadCount } = useNotificationStore();
  const { toast } = useToast();
  const router = useRouter();

  const handleOrderStatus = useCallback((data: any) => {
    console.log('订单状态变更:', data);

    const action = ORDER_ACTION_MESSAGE[data.action] || {
      title: '订单状态变更',
      desc: (d: any) => `订单 ${d.order_no} 状态更新为：${ORDER_STATUS_TEXT[d.status] || '未知'}`,
    };

    toast({
      title: action.title,
      description: action.desc(data),
      duration: 6000,
    });

    queryClient.invalidateQueries({ queryKey: ['orders'] });
    queryClient.invalidateQueries({ queryKey: ['merchant-orders'] });
    queryClient.invalidateQueries({ queryKey: ['order', data.order_id] });
    queryClient.invalidateQueries({ queryKey: ['merchant-info'] });

    // 原生 App 推送（Android/iOS WebView）
    if ((window as any).NativeApp?.showNotification) {
      (window as any).NativeApp.showNotification(action.title, action.desc(data));
      (window as any).NativeApp.vibrate?.();
    } else if ('Notification' in window && Notification.permission === 'granted') {
      const n = new Notification(action.title, {
        body: action.desc(data),
        icon: '/favicon.svg',
        tag: `order-${data.order_id}`,
      });
      n.onclick = () => {
        window.focus();
        router.push(`/order/${data.order_id}`);
      };
    }
  }, [toast, queryClient, router]);

  const handleBalanceChange = useCallback((data: any) => {
    console.log('余额变更:', data);

    const isDeposit = data.asset === 'DEPOSIT';
    const title = isDeposit ? '保证金变动' : '余额变更';
    const desc = data.detail
      || (isDeposit && data.deposit_amount ? `当前保证金: ${parseFloat(data.deposit_amount).toFixed(2)} USDT` : `您的${data.asset || 'USDT'}余额已更新`);

    toast({ title, description: desc, duration: 5000 });

    queryClient.invalidateQueries({ queryKey: ['merchant-info'] });
    queryClient.invalidateQueries({ queryKey: ['merchantInfo'] });
    queryClient.invalidateQueries({ queryKey: ['member-assets'] });
    queryClient.invalidateQueries({ queryKey: ['asset-logs'] });
    queryClient.invalidateQueries({ queryKey: ['withdraw-balance'] });
  }, [toast, queryClient]);

  const refetchCriticalData = useCallback(() => {
    queryClient.invalidateQueries({ queryKey: ['orders'] });
    queryClient.invalidateQueries({ queryKey: ['merchant-orders'] });
    queryClient.invalidateQueries({ queryKey: ['merchant-info'] });
    queryClient.invalidateQueries({ queryKey: ['merchantInfo'] });
    queryClient.invalidateQueries({ queryKey: ['member-assets'] });
    queryClient.invalidateQueries({ queryKey: ['withdraw-balance'] });
  }, [queryClient]);

  useEffect(() => {
    if (!userId || !token) return;

    console.log('[WS-Hook] 开始监听用户频道', userId);

    let echo: any;
    try {
      echo = getEcho(token);
      console.log('[WS-Hook] Echo实例创建成功');
    } catch (err) {
      console.error('[WS-Hook] Echo初始化失败', err);
      return;
    }

    const channel = echo.private(`user.${userId}`);
    console.log('[WS-Hook] 已订阅频道 user.' + userId);

    channel.listen('.NewCustomerServiceMessage', (data: any) => {
      console.log('收到客服消息:', data);
      incrementUnreadCount();
      queryClient.invalidateQueries({ queryKey: ['unread-count'] });
      queryClient.invalidateQueries({ queryKey: ['customer-service-messages'] });

      toast({
        title: '新客服消息',
        description: data.content || '您收到一条新的客服消息',
        duration: 5000,
      });

      if ((window as any).NativeApp?.showNotification) {
        (window as any).NativeApp.showNotification('新客服消息', data.content || '您收到一条新的客服消息');
        (window as any).NativeApp.vibrate?.();
      } else if ('Notification' in window && Notification.permission === 'granted') {
        new Notification('新客服消息', {
          body: data.content || '您收到一条新的客服消息',
          icon: '/favicon.svg',
        });
      }
    });

    channel.listen('.OrderStatusChanged', handleOrderStatus);
    channel.listen('.BalanceChanged', handleBalanceChange);

    const onVisible = () => {
      if (document.visibilityState === 'visible') {
        console.log('[WS-Hook] 页面回前台，补偿拉取关键数据');
        refetchCriticalData();
      }
    };
    document.addEventListener('visibilitychange', onVisible);

    return () => {
      console.log('[WS-Hook] 停止监听', userId);
      document.removeEventListener('visibilitychange', onVisible);
      channel.stopListening('.NewCustomerServiceMessage');
      channel.stopListening('.OrderStatusChanged');
      channel.stopListening('.BalanceChanged');
      echo.leave(`user.${userId}`);
    };
  }, [userId, token, queryClient, incrementUnreadCount, handleOrderStatus, handleBalanceChange, refetchCriticalData]);
}

export function requestNotificationPermission() {
  if ('Notification' in window && Notification.permission === 'default') {
    Notification.requestPermission();
  }
}
