import { useEffect, useCallback } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { getToken } from '@/lib/api';
import { listenToOrderChat } from '@/lib/echo';
import { useToast } from '@/components/ui/use-toast';
import type { ChatMessage } from '@/types';

/**
 * WebSocket聊天Hook
 * 自动监听订单聊天消息并更新缓存
 */
export function useWebSocketChat(orderId: number | undefined) {
  const queryClient = useQueryClient();
  const { toast } = useToast();

  const handleNewMessage = useCallback(
    (newMessage: ChatMessage) => {
      console.log('收到实时消息:', newMessage);

      // 更新消息列表缓存
      queryClient.setQueryData(
        ['chat-messages', orderId],
        (oldMessages: ChatMessage[] | undefined) => {
          if (!oldMessages) return [newMessage];
          
          // 避免重复消息
          if (oldMessages.some((msg) => msg.id === newMessage.id)) {
            return oldMessages;
          }
          
          return [...oldMessages, newMessage];
        }
      );

      // 显示通知（如果不是自己发的消息）
      // TODO: 需要判断当前用户ID
      if (newMessage.senderType !== 1) {
        toast({
          title: '新消息',
          description:
            newMessage.msgType === 1 ? newMessage.content : '收到一张图片',
        });
      }
    },
    [orderId, queryClient, toast]
  );

  useEffect(() => {
    if (!orderId) return;

    // 检查是否启用WebSocket
    const useWebSocket = process.env.NEXT_PUBLIC_USE_WEBSOCKET === 'true';

    if (useWebSocket) {
      // WebSocket模式
      const token = getToken();
      if (!token) {
        console.warn('未登录，无法建立WebSocket连接');
        return;
      }

      console.log('开始监听订单聊天 (WebSocket):', orderId);

      // 监听新消息
      const unsubscribe = listenToOrderChat(orderId, token, handleNewMessage);

      // 清理函数
      return () => {
        console.log('停止监听订单聊天:', orderId);
        unsubscribe();
      };
    } else {
      // 轮询模式（默认）
      console.log('使用轮询模式，每5秒刷新');
      
      const interval = setInterval(() => {
        queryClient.invalidateQueries({ queryKey: ['chat-messages', orderId] });
      }, 5000);

      return () => {
        clearInterval(interval);
      };
    }
  }, [orderId, handleNewMessage, queryClient]);
}
