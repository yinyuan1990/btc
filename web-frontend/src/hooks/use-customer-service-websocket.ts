import { useEffect, useCallback } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { getToken } from '@/lib/api';
import { listenToCustomerService } from '@/lib/echo';
import { useToast } from '@/components/ui/use-toast';
import type { CustomerServiceMessage } from '@/types';

/**
 * 客服WebSocket Hook
 * 自动监听客服消息并更新缓存
 */
export function useCustomerServiceWebSocket(userId: number | undefined) {
  const queryClient = useQueryClient();
  const { toast } = useToast();

  const handleNewMessage = useCallback(
    (newMessage: CustomerServiceMessage) => {
      console.log('收到客服实时消息:', newMessage);

      // 更新消息列表缓存
      queryClient.setQueryData(
        ['customer-service-messages'],
        (oldData: any) => {
          const oldMessages = oldData?.data || [];
          
          // 避免重复消息
          if (oldMessages.some((msg: CustomerServiceMessage) => msg.id === newMessage.id)) {
            return oldData;
          }
          
          return {
            ...oldData,
            data: [...oldMessages, newMessage],
          };
        }
      );

      // 显示通知（如果是客服发的消息）
      if (newMessage.senderType === 3) {
        toast({
          title: '客服回复',
          description:
            newMessage.msgType === 1 ? newMessage.content : '收到一张图片',
        });
      }
    },
    [queryClient, toast]
  );

  useEffect(() => {
    if (!userId) return;

    // 检查是否启用WebSocket
    const useWebSocket = process.env.NEXT_PUBLIC_USE_WEBSOCKET === 'true';

    if (useWebSocket) {
      // WebSocket模式
      const token = getToken();
      if (!token) {
        console.warn('未登录，无法建立WebSocket连接');
        return;
      }

      console.log('开始监听客服消息 (WebSocket):', userId);

      // 监听新消息
      const unsubscribe = listenToCustomerService(userId, token, handleNewMessage);

      // 清理函数
      return () => {
        console.log('停止监听客服消息:', userId);
        unsubscribe();
      };
    } else {
      const interval = setInterval(() => {
        if (typeof document !== 'undefined' && document.hidden) return;
        queryClient.invalidateQueries({ queryKey: ['customer-service-messages'] });
      }, 30_000);

      return () => {
        clearInterval(interval);
      };
    }
  }, [userId, handleNewMessage, queryClient]);
}
