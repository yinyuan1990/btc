'use client';

import { useState, useEffect, useRef } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useToast } from '@/components/ui/use-toast';
import api, { getToken } from '@/lib/api';
import { sendMessage as sendChatMessage } from '@/lib/api/order';
import { useWebSocketChat } from '@/hooks/use-websocket-chat';
import { Send, Image as ImageIcon } from 'lucide-react';
import type { ChatMessage } from '@/types';

interface ChatWindowProps {
  orderId: number;
  isBuyer?: boolean;
  orderStatus?: number;
  timeoutAt?: string;
}

export function ChatWindow({ orderId, isBuyer = true, orderStatus = 0, timeoutAt }: ChatWindowProps) {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [message, setMessage] = useState('');
  const messagesEndRef = useRef<HTMLDivElement>(null);
  const [timeLeft, setTimeLeft] = useState<number>(0);

  // 使用WebSocket Hook监听实时消息
  useWebSocketChat(orderId);

  // 获取聊天消息（初始加载）
  const { data: messagesResponse, isLoading, error } = useQuery({
    queryKey: ['chat-messages', orderId],
    queryFn: async () => {
      console.log('正在获取聊天消息，订单ID:', orderId);
      try {
        const response = await api.get<{ code: number; data: ChatMessage[] }>(`/escrow/chat/${orderId}`);
        console.log('聊天API响应:', response);
        return response; // 返回整个响应 { code: 0, data: [...] }
      } catch (err) {
        console.error('聊天API错误:', err);
        throw err;
      }
    },
  });

  const messages = (messagesResponse as any)?.data || [];
  
  console.log('messagesResponse:', messagesResponse);
  console.log('messages:', messages);
  console.log('messages length:', messages.length);
  console.log('isLoading:', isLoading);
  console.log('error:', error);

  // 获取当前用户信息
  const { data: userResponse } = useQuery({
    queryKey: ['user-info'],
    queryFn: async () => {
      const response = await api.get<{ code: number; data: { id: number } }>('/user/info');
      return response;
    },
  });

  const userId = (userResponse as any)?.data?.id;

  // 发送消息
  const sendMessage = useMutation({
    mutationFn: async (params: { content: string; msgType: number; fileUrl?: string }) => {
      const response = await sendChatMessage({
        order_id: orderId,
        msg_type: params.msgType,
        content: params.content,
        file_url: params.fileUrl,
      });
      return response;
    },
    onSuccess: (response, variables) => {
      // 立即添加消息到本地缓存（乐观更新）
      const newMessage = {
        id: (response as any)?.data?.id || Date.now(),
        orderId: orderId,
        senderId: userId,
        senderType: 1, // 当前用户
        msgType: variables.msgType,
        content: variables.content,
        fileUrl: variables.fileUrl,
        isRead: 0,
        createdAt: new Date().toISOString(),
      };

      queryClient.setQueryData(
        ['chat-messages', orderId],
        (oldData: any) => {
          const oldMessages = oldData?.data || [];
          return {
            ...oldData,
            data: [...oldMessages, newMessage],
          };
        }
      );

      setMessage('');
    },
  });

  // 上传图片
  const uploadImage = useMutation({
    mutationFn: async (file: File) => {
      const formData = new FormData();
      formData.append('image', file);
      // 使用独立的上传端点
      const token = getToken();
      const response = await fetch('/api/escrow/upload/image', {
        method: 'POST',
        headers: {
          'Authorization': `Bearer ${token}`,
        },
        body: formData,
      });
      const data = await response.json();
      if (data.code !== 0) {
        throw new Error(data.message || '上传失败');
      }
      return data.data.url;
    },
    onSuccess: (url) => {
      // 发送图片消息
      sendMessage.mutate({
        content: url, // 图片URL作为content
        msgType: 2, // 图片消息
        fileUrl: url, // file_url参数
      });
    },
    onError: (error) => {
      toast({
        title: '上传失败',
        description: error instanceof Error ? error.message : '图片上传失败，请重试',
        variant: 'destructive',
      });
    },
  });

  // 倒计时逻辑
  useEffect(() => {
    if (!timeoutAt) return;

    const updateCountdown = () => {
      const now = new Date().getTime();
      const target = new Date(timeoutAt).getTime();
      const diff = Math.max(0, target - now);
      setTimeLeft(diff);
    };

    updateCountdown();
    const timer = setInterval(updateCountdown, 1000);

    return () => clearInterval(timer);
  }, [timeoutAt]);

  // 自动滚动到底部
  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages]);

  const handleSend = () => {
    if (!message.trim()) return;

    sendMessage.mutate({
      content: message,
      msgType: 1, // 文本消息
    });
  };

  const handleImageUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    // 验证文件类型
    if (!file.type.startsWith('image/')) {
      toast({
        title: '文件类型错误',
        description: '请选择图片文件',
        variant: 'destructive',
      });
      return;
    }

    // 验证文件大小（最大5MB）
    if (file.size > 5 * 1024 * 1024) {
      toast({
        title: '文件过大',
        description: '图片大小不能超过5MB',
        variant: 'destructive',
      });
      return;
    }

    uploadImage.mutate(file);
  };

  // 格式化倒计时
  const formatTimeLeft = (ms: number) => {
    const minutes = Math.floor(ms / 60000);
    const seconds = Math.floor((ms % 60000) / 1000);
    return `${minutes}:${seconds.toString().padStart(2, '0')}`;
  };

  // 倒计时小于5分钟时显示红色
  const isTimeWarning = timeLeft > 0 && timeLeft < 5 * 60 * 1000;

  // 差异化提示词
  const roleHint = isBuyer
    ? '请勿透露任何付款凭证、密码等敏感信息，谨防诈骗'
    : '请核验买家付款凭证，确认收款后再释放USDT';

  return (
    <div className="flex flex-col h-[500px]">
      {/* 顶部安全提醒 */}
      <div className="bg-orange-100 border-b border-orange-200 p-3">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2 text-orange-800">
            <svg className="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
              <path fillRule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clipRule="evenodd" />
            </svg>
            <span className="text-sm font-medium">{roleHint}</span>
          </div>
          {/* 倒计时显示 */}
          {timeLeft > 0 && orderStatus === 1 && (
            <div
              className={`flex items-center gap-1 text-sm font-bold ${
                isTimeWarning ? 'text-red-600 animate-pulse' : 'text-orange-800'
              }`}
            >
              <svg className="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                <path fillRule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clipRule="evenodd" />
              </svg>
              {formatTimeLeft(timeLeft)}
            </div>
          )}
        </div>
      </div>

      {/* 消息列表 */}
      <div className="flex-1 overflow-y-auto p-4 space-y-3">
        {messages && Array.isArray(messages) && messages.length > 0 ? (
          messages.map((msg: ChatMessage) => (
            <MessageBubble key={msg.id} message={msg} />
          ))
        ) : (
          <div className="text-center text-gray-400 py-8">
            暂无消息
          </div>
        )}
        <div ref={messagesEndRef} />
      </div>

      {/* 输入框 */}
      <div className="border-t p-4">
        <div className="flex gap-2">
          <Input
            value={message}
            onChange={(e) => setMessage(e.target.value)}
            onKeyPress={(e) => e.key === 'Enter' && handleSend()}
            placeholder="输入消息..."
            disabled={sendMessage.isPending}
          />
          
          {/* 图片上传 */}
          <label className="cursor-pointer">
            <input
              type="file"
              accept="image/*"
              className="hidden"
              onChange={handleImageUpload}
              disabled={uploadImage.isPending}
            />
            <Button
              type="button"
              variant="outline"
              size="icon"
              disabled={uploadImage.isPending}
              asChild
            >
              <span>
                <ImageIcon className="h-4 w-4" />
              </span>
            </Button>
          </label>

          {/* 发送按钮 */}
          <Button
            onClick={handleSend}
            disabled={!message.trim() || sendMessage.isPending}
            size="icon"
          >
            <Send className="h-4 w-4" />
          </Button>
        </div>
      </div>
    </div>
  );
}

function MessageBubble({ message }: { message: ChatMessage }) {
  const isSystem = message.senderType === 3; // 系统消息
  const isSelf = message.senderType === 1; // 假设1是当前用户

  // 调试日志
  console.log('MessageBubble 渲染消息:', {
    id: message.id,
    msgType: message.msgType,
    msgTypeType: typeof message.msgType,
    content: message.content,
    fileUrl: message.fileUrl,
    senderType: message.senderType,
  });

  // 系统消息居中显示
  if (isSystem) {
    return (
      <div className="flex justify-center my-4">
        <div className="bg-gray-100 text-gray-600 text-xs px-4 py-2 rounded-full max-w-[80%] text-center">
          {message.content}
        </div>
      </div>
    );
  }

  // 判断是否是图片消息
  // msgType 从后端返回的是数字类型
  const isImageMessage = 
    message.msgType === 2 || 
    (message.content && (
      message.content.includes('/storage/chat/') ||
      message.content.includes('/storage/avatars/') ||
      message.content.match(/\.(jpg|jpeg|png|gif|webp)$/i)
    ));

  return (
    <div className={`flex ${isSelf ? 'justify-end' : 'justify-start'}`}>
      <div
        className={`max-w-[70%] rounded-lg p-3 ${
          isSelf
            ? 'bg-blue-500 text-white'
            : 'bg-gray-100 text-gray-900'
        }`}
      >
        {isImageMessage ? (
          // 图片消息
          <img
            src={message.fileUrl || message.content}
            alt="图片"
            className="max-w-full rounded cursor-pointer"
            onClick={() => window.open(message.fileUrl || message.content, '_blank')}
          />
        ) : (
          // 文本消息
          <p className="text-sm whitespace-pre-wrap break-words">{message.content}</p>
        )}
        
        <div className={`text-xs mt-1 ${isSelf ? 'text-blue-100' : 'text-gray-500'}`}>
          {new Date(message.createdAt).toLocaleTimeString('zh-CN', {
            hour: '2-digit',
            minute: '2-digit',
          })}
        </div>
      </div>
    </div>
  );
}
