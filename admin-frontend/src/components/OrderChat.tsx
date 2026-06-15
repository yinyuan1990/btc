import { useState, useEffect, useRef } from 'react';
import { Card, Input, Button, message, Space, Alert } from 'antd';
import { SendOutlined, PictureOutlined } from '@ant-design/icons';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import request from '@/lib/request';
import { listenToOrderChat } from '@/lib/echo';
import dayjs from 'dayjs';

interface ChatMessage {
  id: number;
  orderId: number;
  senderId: number;
  senderType: number; // 1=会员 2=承兑商 3=客服/系统
  msgType: number;
  content: string;
  fileUrl?: string;
  isRead: boolean;
  createdAt: string;
}

interface OrderChatProps {
  orderId: number;
}

export default function OrderChat({ orderId }: OrderChatProps) {
  const [messageText, setMessageText] = useState('');
  const [imageFile, setImageFile] = useState<File | null>(null);
  const messagesEndRef = useRef<HTMLDivElement>(null);
  const queryClient = useQueryClient();

  // 检查是否启用WebSocket
  const useWebSocket = import.meta.env.VITE_USE_WEBSOCKET === 'true';

  // 如果orderId无效，显示提示信息
  if (!orderId || isNaN(orderId) || orderId <= 0) {
    return (
      <Card id="chat" title="订单聊天">
        <div style={{ textAlign: 'center', padding: 40, color: '#999' }}>
          订单ID无效，无法加载聊天记录
        </div>
      </Card>
    );
  }

  // 获取聊天消息
  const { data: messagesData } = useQuery({
    queryKey: ['admin-chat-messages', orderId],
    queryFn: async () => {
      const res = await request.get(`/admin/order/${orderId}/chat`);
      return res.data;
    },
    refetchInterval: useWebSocket ? false : 5000, // WebSocket模式不轮询，轮询模式每5秒刷新
    enabled: !isNaN(orderId) && orderId > 0, // 只有当orderId有效时才执行查询
  });

  const messages: ChatMessage[] = messagesData || [];

  // WebSocket实时监听
  useEffect(() => {
    if (!useWebSocket || !orderId) return;

    const token = localStorage.getItem('admin_token');
    if (!token) {
      console.warn('未登录，无法建立WebSocket连接');
      return;
    }

    console.log('管理端开始监听订单聊天 (WebSocket):', orderId);

    // 监听新消息
    const unsubscribe = listenToOrderChat(orderId, token, (event: any) => {
      console.log('管理端收到实时消息:', event);
      
      // 更新消息列表
      queryClient.invalidateQueries({ queryKey: ['admin-chat-messages', orderId] });
    });

    // 清理函数
    return () => {
      console.log('管理端停止监听订单聊天:', orderId);
      unsubscribe();
    };
  }, [orderId, useWebSocket, queryClient]);

  // 发送消息
  const sendMutation = useMutation({
    mutationFn: async (params: { content: string; msgType: number; fileUrl?: string }) => {
      return request.post(`/admin/order/${orderId}/chat/send`, {
        content: params.content,
        msg_type: params.msgType,
        file_url: params.fileUrl,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin-chat-messages', orderId] });
      setMessageText('');
      setImageFile(null);
      message.success('消息已发送');
    },
    onError: () => {
      message.error('发送失败');
    },
  });

  // 自动滚动到底部
  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages]);

  const handleSend = async () => {
    if (!messageText.trim() && !imageFile) {
      message.warning('请输入消息内容或选择图片');
      return;
    }

    try {
      let fileUrl: string | undefined;
      
      if (imageFile) {
        // 上传图片
        const formData = new FormData();
        formData.append('image', imageFile);
        
        const uploadRes = await request.post('/admin/upload/image', formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        
        // 检查响应格式
        if (uploadRes.code === 0 || uploadRes.code === 200) {
          fileUrl = uploadRes.data?.url || uploadRes.data?.data?.url;
        } else {
          message.error(uploadRes.message || '图片上传失败');
          return;
        }
        
        if (!fileUrl) {
          message.error('图片上传失败：未返回图片URL');
          return;
        }
      }

      sendMutation.mutate({
        content: messageText.trim() || '[图片]',
        msgType: imageFile ? 2 : 1,
        fileUrl,
      });
    } catch (error) {
      message.error('发送失败');
      console.error('发送消息失败:', error);
    }
  };

  const getSenderLabel = (senderType: number) => {
    switch (senderType) {
      case 1:
        return '会员';
      case 2:
        return '承兑商';
      case 3:
        return '系统';
      default:
        return '未知';
    }
  };

  return (
    <Card id="chat" title="订单聊天" style={{ marginTop: 12 }}>
      <Alert
        type="warning"
        showIcon
        message="安全提示"
        description="请在核验支付凭证/打款截图后再做处理。如遇可疑信息或线下转账请求，先中止并核实。"
        style={{ marginBottom: 12 }}
      />
      <div
        style={{
          height: 400,
          overflowY: 'auto',
          marginBottom: 16,
          padding: 16,
          backgroundColor: '#f5f5f5',
          borderRadius: 4,
        }}
      >
        {messages.length === 0 ? (
          <div style={{ textAlign: 'center', color: '#999', paddingTop: 100 }}>
            暂无聊天记录
          </div>
        ) : (
          messages.map((msg) => (
            <div
              key={msg.id}
              style={{
                marginBottom: 16,
                display: 'flex',
                flexDirection: msg.senderType === 3 ? 'row' : 'column',
                justifyContent: msg.senderType === 3 ? 'center' : 'flex-start',
              }}
            >
              {msg.senderType === 3 ? (
                // 系统消息居中显示
                <div
                  style={{
                    backgroundColor: '#e8e8e8',
                    padding: '6px 16px',
                    borderRadius: 12,
                    fontSize: 12,
                    color: '#666',
                  }}
                >
                  {msg.content}
                </div>
              ) : (
                // 普通消息
                <>
                  <div style={{ fontSize: 12, color: '#999', marginBottom: 4 }}>
                    <span style={{ fontWeight: 'bold', color: '#333' }}>
                      {getSenderLabel(msg.senderType)}
                    </span>
                    {' · '}
                    {dayjs(msg.createdAt).format('MM-DD HH:mm')}
                  </div>
                  <div
                    style={{
                      backgroundColor: msg.senderType === 1 ? '#1890ff' : '#fff',
                      color: msg.senderType === 1 ? '#fff' : '#333',
                      padding: '8px 12px',
                      borderRadius: 8,
                      maxWidth: '70%',
                      wordBreak: 'break-word',
                      border: msg.senderType === 1 ? 'none' : '1px solid #d9d9d9',
                    }}
                  >
                    {msg.msgType === 2 && msg.fileUrl ? (
                      <a href={msg.fileUrl} target="_blank" rel="noreferrer">
                        <img
                          src={msg.fileUrl}
                          alt="图片消息"
                          style={{ maxWidth: '100%', borderRadius: 6, display: 'block' }}
                        />
                      </a>
                    ) : (
                      msg.content
                    )}
                  </div>
                </>
              )}
            </div>
          ))
        )}
        <div ref={messagesEndRef} />
      </div>

      {/* 发送消息 */}
      <Space.Compact style={{ width: '100%', marginTop: 8 }}>
        <Input
          placeholder="输入客服消息..."
          value={messageText}
          onChange={(e) => setMessageText(e.target.value)}
          onPressEnter={handleSend}
          disabled={sendMutation.isPending}
        />
        <Button
          icon={<PictureOutlined />}
          disabled={sendMutation.isPending}
          onClick={() => {
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/*';
            input.onchange = (e: any) => {
              const file = e.target.files?.[0];
              if (file) setImageFile(file);
            };
            input.click();
          }}
        />
        <Button
          type="primary"
          icon={<SendOutlined />}
          onClick={handleSend}
          loading={sendMutation.isPending}
        >
          发送
        </Button>
      </Space.Compact>
      {imageFile && (
        <div style={{ marginTop: 6, fontSize: 12, color: '#1890ff' }}>
          已选择图片：{imageFile.name}{' '}
          <Button
            type="link"
            size="small"
            style={{ padding: 0, height: 'auto' }}
            onClick={() => setImageFile(null)}
          >
            取消
          </Button>
        </div>
      )}
    </Card>
  );
}
