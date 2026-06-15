'use client';

import { useState, useEffect, useRef } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useToast } from '@/components/ui/use-toast';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import api, { getToken } from '@/lib/api';
import { Send, Image as ImageIcon, FileText, Search, Paperclip, X, Zap } from 'lucide-react';
import type { CustomerServiceMessage, CustomerServiceTicket } from '@/types';
import { TicketDetailDialog } from './ticket-detail-dialog';
import { useCustomerServiceWebSocket } from '@/hooks/use-customer-service-websocket';

const TICKET_STATUS_MAP = {
  0: { label: '待处理', color: 'bg-yellow-500/10 text-yellow-500 border-yellow-500/20' },
  1: { label: '处理中', color: 'bg-blue-500/10 text-blue-500 border-blue-500/20' },
  2: { label: '已完成', color: 'bg-green-500/10 text-green-500 border-green-500/20' },
  3: { label: '已关闭', color: 'bg-gray-500/10 text-gray-500 border-gray-500/20' },
};

const ISSUE_TYPES = [
  { value: 'order', label: '订单问题' },
  { value: 'account', label: '账户问题' },
  { value: 'payment', label: '支付问题' },
  { value: 'other', label: '其他问题' },
];

const QUICK_REPLIES = [
  '订单支付遇到问题',
  '如何取消订单？',
  '提现多久到账？',
  '如何联系承兑商？',
  '账户安全问题',
];

interface CustomerServiceChatProps {
  orderId?: string;
}

export function CustomerServiceChat({ orderId: initialOrderId }: CustomerServiceChatProps = {}) {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [activeTab, setActiveTab] = useState('chat');
  const [message, setMessage] = useState('');
  const [ticketTitle, setTicketTitle] = useState('');
  const [ticketContent, setTicketContent] = useState('');
  const [ticketIssueType, setTicketIssueType] = useState<string>('');
  const [ticketOrderId, setTicketOrderId] = useState<string>(initialOrderId || '');
  const [ticketImages, setTicketImages] = useState<File[]>([]);
  const [showQuickReplies, setShowQuickReplies] = useState(true);
  const [selectedTicket, setSelectedTicket] = useState<CustomerServiceTicket | null>(null);
  const [showTicketDetail, setShowTicketDetail] = useState(false);
  const messagesEndRef = useRef<HTMLDivElement>(null);
  const chatImageInputRef = useRef<HTMLInputElement>(null);
  const ticketImageInputRef = useRef<HTMLInputElement>(null);

  // 获取当前用户信息
  const { data: userResponse } = useQuery({
    queryKey: ['user-info'],
    queryFn: async () => {
      const response = await api.get<{ code: number; data: { id: number } }>('/user/info');
      return response;
    },
  });

  const userId = (userResponse as any)?.data?.id;

  // 使用WebSocket监听客服消息
  useCustomerServiceWebSocket(userId);

  const { data: messagesResponse } = useQuery({
    queryKey: ['customer-service-messages'],
    queryFn: async () => {
      const response = await api.get<{ code: number; data: CustomerServiceMessage[] }>('/escrow/customer-service/messages');
      return response;
    },
    refetchInterval: process.env.NEXT_PUBLIC_USE_WEBSOCKET === 'true' ? false : 20_000,
    refetchIntervalInBackground: false,
    staleTime: 10_000,
  });

  const messages = (messagesResponse as any)?.data || [];
  const unreadCount = messages.filter((m: CustomerServiceMessage) => !m.isRead && m.senderType === 3).length;

  const { data: ticketsResponse, refetch: refetchTickets } = useQuery({
    queryKey: ['customer-service-tickets'],
    queryFn: async () => {
      console.log('🔍 获取工单列表...');
      const response = await api.get<{ code: number; data: CustomerServiceTicket[] }>('/escrow/customer-service/tickets');
      console.log('📨 工单API返回:', response);
      return response;
    },
    enabled: activeTab === 'tickets',
  });

  const tickets = (ticketsResponse as any)?.data || [];
  console.log('📋 解析后的工单数量:', tickets.length);

  const sendMessage = useMutation({
    mutationFn: async (params: { content: string; msgType: number; fileUrl?: string; orderId?: string }) => {
      const response = await api.post('/escrow/customer-service/send', {
        msg_type: params.msgType,
        content: params.content,
        file_url: params.fileUrl,
        order_id: params.orderId || initialOrderId,
      });
      return response;
    },
    onSuccess: (response, variables) => {
      // 立即添加消息到本地缓存（乐观更新）
      const newMessage = {
        id: (response as any)?.data?.id || Date.now(),
        userId: userId,
        senderId: userId,
        senderType: 1, // 用户
        msgType: variables.msgType,
        content: variables.content,
        fileUrl: variables.fileUrl,
        isRead: 0,
        createdAt: new Date().toISOString(),
      };

      queryClient.setQueryData(
        ['customer-service-messages'],
        (oldData: any) => {
          const oldMessages = oldData?.data || [];
          return {
            ...oldData,
            data: [...oldMessages, newMessage],
          };
        }
      );

      setMessage('');
      setShowQuickReplies(false);
    },
    onError: () => {
      toast({
        title: '发送失败',
        description: '请稍后重试',
        variant: 'destructive',
      });
    },
  });


  const submitTicket = useMutation({
    mutationFn: async (params: { 
      title: string; 
      content: string; 
      issueType: string;
      orderId?: string;
      images?: string[];
    }) => {
      return api.post('/escrow/customer-service/ticket/submit', {
        title: params.title,
        content: params.content,
        issue_type: params.issueType,
        order_id: params.orderId,
        images: params.images,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['customer-service-tickets'] });
      setTicketTitle('');
      setTicketContent('');
      setTicketIssueType('');
      setTicketOrderId('');
      setTicketImages([]);
      setActiveTab('tickets');
      toast({
        title: '工单已提交',
        description: '客服将在 10 分钟内回复',
      });
    },
    onError: () => {
      toast({
        title: '提交失败',
        description: '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  useEffect(() => {
    const container = messagesEndRef.current?.parentElement;
    if (container) {
      container.scrollTop = container.scrollHeight;
    }
  }, [messages]);

  const handleSend = async () => {
    if (!message.trim()) return;
    sendMessage.mutate({ content: message, msgType: 1 });
  };

  const handleQuickReply = (text: string) => {
    setMessage(text);
    setShowQuickReplies(false);
  };

  const [sendingImage, setSendingImage] = useState(false);

  const handleChatImageSelect = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(e.target.files || []);
    if (chatImageInputRef.current) chatImageInputRef.current.value = '';
    if (files.length === 0) return;

    for (const file of files) {
      if (!file.type.startsWith('image/')) {
        toast({ title: '请选择图片文件', variant: 'destructive' });
        return;
      }
      if (file.size > 5 * 1024 * 1024) {
        toast({ title: '图片大小不能超过5MB', variant: 'destructive' });
        return;
      }
    }

    setSendingImage(true);
    for (const file of files) {
      try {
        const formData = new FormData();
        formData.append('image', file);
        const token = getToken();
        const response = await fetch('/api/escrow/upload/image', {
          method: 'POST',
          headers: { 'Authorization': `Bearer ${token}` },
          body: formData,
        });
        const data = await response.json();
        if (data.code !== 0) throw new Error(data.message || '上传失败');
        const url = data.data.url;
        sendMessage.mutate({ content: url, msgType: 2, fileUrl: url });
      } catch (err) {
        toast({
          title: '图片发送失败',
          description: err instanceof Error ? err.message : '请重试',
          variant: 'destructive',
        });
      }
    }
    setSendingImage(false);
  };

  const handleTicketImageSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(e.target.files || []);
    if (files.length + ticketImages.length > 3) {
      toast({
        title: '最多上传3张图片',
        variant: 'destructive',
      });
      return;
    }
    setTicketImages([...ticketImages, ...files]);
  };



  const removeTicketImage = (index: number) => {
    setTicketImages(ticketImages.filter((_, i) => i !== index));
  };

  const handleSubmitTicket = async () => {
    if (!ticketTitle.trim() || !ticketContent.trim() || !ticketIssueType) {
      toast({
        title: '请填写完整信息',
        variant: 'destructive',
      });
      return;
    }

    // 工单暂时只支持文字，带图片时给出明确错误提示而不是“开发中”
    if (ticketImages.length > 0) {
      toast({
        title: '暂不支持在工单中直接上传图片',
        description: '如需提供截图，请先提交工单，客服会告诉你补充材料的方式',
        variant: 'destructive',
      });
      return;
    }

    submitTicket.mutate({
      title: ticketTitle,
      content: ticketContent,
      issueType: ticketIssueType,
      orderId: ticketOrderId || initialOrderId || undefined,
    });
  };

  return (
    <div className="flex-1 min-h-0 flex flex-col bg-[#1a1d26]">
      <Tabs value={activeTab} onValueChange={setActiveTab} className="flex-1 min-h-0 flex flex-col">
        <TabsList className="grid w-full grid-cols-3 bg-[#0f1116] border-b border-gray-800 rounded-none h-12">
          <TabsTrigger 
            value="chat" 
            className="relative data-[state=active]:bg-transparent data-[state=active]:text-[#3b82f6] data-[state=active]:shadow-none data-[state=active]:border-b-2 data-[state=active]:border-[#3b82f6] rounded-none text-gray-400 font-medium"
          >
            在线咨询
            {unreadCount > 0 && (
              <span className="absolute -top-1 -right-1 bg-red-500 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center">
                {unreadCount}
              </span>
            )}
          </TabsTrigger>
          <TabsTrigger 
            value="ticket"
            className="data-[state=active]:bg-transparent data-[state=active]:text-[#3b82f6] data-[state=active]:shadow-none data-[state=active]:border-b-2 data-[state=active]:border-[#3b82f6] rounded-none text-gray-400 font-medium"
          >
            提交工单
          </TabsTrigger>
          <TabsTrigger 
            value="tickets"
            className="data-[state=active]:bg-transparent data-[state=active]:text-[#3b82f6] data-[state=active]:shadow-none data-[state=active]:border-b-2 data-[state=active]:border-[#3b82f6] rounded-none text-gray-400 font-medium"
          >
            我的工单
          </TabsTrigger>
        </TabsList>

        <TabsContent value="chat" className="flex-1 min-h-0 m-0 p-0 data-[state=active]:grid grid-rows-[minmax(0,1fr)_auto]">
          <div className="overflow-y-auto p-4 space-y-3">
            {messages && messages.length > 0 ? (
              <>
                {messages.map((msg: CustomerServiceMessage) => (
                  <MessageBubble key={msg.id} message={msg} />
                ))}
              </>
            ) : (
              <div className="text-center text-gray-500 py-8">
                <MessageCircle className="h-16 w-16 mx-auto mb-3 opacity-30" />
                <p className="text-base font-medium">暂无消息</p>
                <p className="text-sm mt-2 opacity-70">有任何问题都可以向我们咨询</p>
              </div>
            )}

            {showQuickReplies && messages.length === 0 && (
              <div className="pt-2">
                <div className="flex items-center gap-2 mb-2">
                  <Zap className="h-4 w-4 text-[#3b82f6]" />
                  <span className="text-xs text-gray-400">常见问题</span>
                </div>
                <div className="flex flex-wrap gap-2">
                  {QUICK_REPLIES.map((reply, index) => (
                    <button
                      key={index}
                      onClick={() => handleQuickReply(reply)}
                      className="px-3 py-1.5 text-xs bg-[#252830] hover:bg-[#2d3139] text-gray-300 rounded-full transition-colors border border-gray-700"
                    >
                      {reply}
                    </button>
                  ))}
                </div>
              </div>
            )}

            <div ref={messagesEndRef} />
          </div>

          <div className="border-t border-gray-800 p-4 bg-[#0f1116]">
            <div className="flex gap-2 items-end">
              <input
                ref={chatImageInputRef}
                type="file"
                accept="image/*"
                multiple
                className="hidden"
                onChange={handleChatImageSelect}
              />
              <Button
                variant="ghost"
                size="icon"
                onClick={() => chatImageInputRef.current?.click()}
                disabled={sendingImage}
                className="text-gray-400 hover:text-gray-300 hover:bg-[#252830] shrink-0"
              >
                {sendingImage ? (
                  <span className="h-5 w-5 border-2 border-gray-400 border-t-transparent rounded-full animate-spin" />
                ) : (
                  <ImageIcon className="h-5 w-5" />
                )}
              </Button>
              <Input
                value={message}
                onChange={(e) => setMessage(e.target.value)}
                onKeyPress={(e) => e.key === 'Enter' && !e.shiftKey && handleSend()}
                placeholder="输入消息..."
                disabled={sendMessage.isPending}
                className="flex-1 bg-[#252830] border-gray-700 text-white placeholder:text-gray-500 focus-visible:ring-[#3b82f6]"
              />
              <Button
                onClick={handleSend}
                disabled={!message.trim() || sendMessage.isPending}
                size="lg"
                className="bg-[#3b82f6] hover:bg-[#2563eb] text-white shrink-0 h-10 px-6"
              >
                <Send className="h-4 w-4 mr-2" />
                发送
              </Button>
            </div>
          </div>
        </TabsContent>

        <TabsContent value="ticket" className="flex-1 min-h-0 m-0 p-4 space-y-4 overflow-y-auto data-[state=active]:flex bg-[#1a1d26]">
          <div className="space-y-4">
            <div>
              <Label className="text-sm font-medium mb-2 block text-gray-300">问题类型 *</Label>
              <Select value={ticketIssueType} onValueChange={setTicketIssueType}>
                <SelectTrigger className="bg-[#252830] border-gray-700 text-white">
                  <SelectValue placeholder="请选择问题类型" />
                </SelectTrigger>
                <SelectContent className="bg-[#252830] border-gray-700">
                  {ISSUE_TYPES.map((type) => (
                    <SelectItem key={type.value} value={type.value} className="text-white hover:bg-[#2d3139]">
                      {type.label}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>

            <div>
              <Label className="text-sm font-medium mb-2 block text-gray-300">订单号（选填）</Label>
              <Input
                value={ticketOrderId}
                onChange={(e) => setTicketOrderId(e.target.value)}
                placeholder="如果与订单相关，请填写订单号"
                className="bg-[#252830] border-gray-700 text-white placeholder:text-gray-500"
              />
            </div>

            <div>
              <Label className="text-sm font-medium mb-2 block text-gray-300">工单标题 *</Label>
              <Input
                value={ticketTitle}
                onChange={(e) => setTicketTitle(e.target.value)}
                placeholder="请简要描述您的问题"
                maxLength={100}
                className="bg-[#252830] border-gray-700 text-white placeholder:text-gray-500"
              />
            </div>

            <div>
              <Label className="text-sm font-medium mb-2 block text-gray-300">问题描述 *</Label>
              <Textarea
                value={ticketContent}
                onChange={(e) => setTicketContent(e.target.value)}
                placeholder="请详细描述您遇到的问题，我们会尽快为您解决..."
                rows={6}
                maxLength={1000}
                className="bg-[#252830] border-gray-700 text-white placeholder:text-gray-500 resize-none"
              />
              <div className="text-xs text-gray-500 mt-1 text-right">
                {ticketContent.length}/1000
              </div>
            </div>

            <div>
              <Label className="text-sm font-medium mb-2 block text-gray-300">上传图片（选填，最多3张）</Label>
              <input
                ref={ticketImageInputRef}
                type="file"
                accept="image/*"
                multiple
                className="hidden"
                onChange={handleTicketImageSelect}
              />
              <div className="flex gap-2 flex-wrap">
                {ticketImages.map((file, index) => (
                  <div key={index} className="relative w-20 h-20 rounded-lg overflow-hidden bg-[#252830] border border-gray-700">
                    <img
                      src={URL.createObjectURL(file)}
                      alt="preview"
                      className="w-full h-full object-cover"
                    />
                    <button
                      onClick={() => removeTicketImage(index)}
                      className="absolute -top-1 -right-1 bg-red-500 text-white rounded-full w-5 h-5 flex items-center justify-center text-xs"
                    >
                      <X className="h-3 w-3" />
                    </button>
                  </div>
                ))}
                {ticketImages.length < 3 && (
                  <button
                    onClick={() => ticketImageInputRef.current?.click()}
                    className="w-20 h-20 rounded-lg bg-[#252830] border-2 border-dashed border-gray-700 hover:border-[#3b82f6] flex items-center justify-center transition-colors"
                  >
                    <Paperclip className="h-6 w-6 text-gray-500" />
                  </button>
                )}
              </div>
            </div>
          </div>

          <Button
            onClick={handleSubmitTicket}
            disabled={submitTicket.isPending}
            size="lg"
            className="w-full bg-[#3b82f6] hover:bg-[#2563eb] text-white h-12 text-base font-medium mt-auto"
          >
            <FileText className="h-5 w-5 mr-2" />
            提交工单
          </Button>
        </TabsContent>

        <TabsContent value="tickets" className="flex-1 min-h-0 m-0 overflow-y-auto p-4 space-y-3 data-[state=active]:block bg-[#1a1d26]">
          {tickets && tickets.length > 0 ? (
            tickets.map((ticket: CustomerServiceTicket) => {
              const statusInfo = TICKET_STATUS_MAP[ticket.status as keyof typeof TICKET_STATUS_MAP];
              const issueTypeLabel = ISSUE_TYPES.find((t) => t.value === ticket.issueType)?.label || ticket.issueType;
              return (
                <div
                  key={ticket.id}
                  className="bg-[#252830] border border-gray-800 rounded-lg p-4 hover:border-gray-700 transition-colors cursor-pointer"
                  onClick={() => {
                    setSelectedTicket(ticket);
                    setShowTicketDetail(true);
                  }}
                >
                  <div className="flex items-start justify-between mb-3">
                    <div className="flex-1">
                      <div className="font-medium text-white mb-1">{ticket.title}</div>
                      <div className="flex items-center gap-2 text-xs text-gray-500">
                        <span className="px-2 py-0.5 bg-[#1a1d26] rounded">{issueTypeLabel}</span>
                        {ticket.orderId && (
                          <span className="px-2 py-0.5 bg-[#1a1d26] rounded">订单 #{ticket.orderId}</span>
                        )}
                      </div>
                    </div>
                    <Badge className={`${statusInfo.color} border`}>{statusInfo.label}</Badge>
                  </div>
                  <p className="text-sm text-gray-400 line-clamp-2 mb-3">{ticket.content}</p>
                  <div className="flex items-center justify-between text-xs text-gray-600">
                    <span>工单号: {ticket.ticketNo || `#${ticket.id}`}</span>
                    <span>{new Date(ticket.createdAt).toLocaleString('zh-CN')}</span>
                  </div>
                </div>
              );
            })
          ) : (
            <div className="text-center text-gray-500 py-12">
              <Search className="h-16 w-16 mx-auto mb-3 opacity-30" />
              <p className="text-base font-medium">暂无工单</p>
              <p className="text-sm mt-2 opacity-70">您还没有提交过工单</p>
            </div>
          )}
        </TabsContent>
      </Tabs>

      <TicketDetailDialog ticket={selectedTicket} open={showTicketDetail} onOpenChange={setShowTicketDetail} />
    </div>
  );
}

function MessageBubble({ message }: { message: CustomerServiceMessage }) {
  const isSystem = message.senderType === 3;

  // 调试日志
  console.log('客服MessageBubble 渲染消息:', {
    id: message.id,
    msgType: message.msgType,
    msgTypeType: typeof message.msgType,
    content: message.content,
    fileUrl: message.fileUrl,
    senderType: message.senderType,
  });

  // 判断是否是图片消息
  // msgType 从后端返回的是数字类型
  const isImageMessage = 
    message.msgType === 2 || 
    (message.content && (
      message.content.includes('/storage/chat/') ||
      message.content.includes('/storage/avatars/') ||
      message.content.match(/\.(jpg|jpeg|png|gif|webp)$/i)
    ));

  // 详细调试日志
  console.log('图片判断结果:', {
    isImageMessage,
    'msgType === 2': message.msgType === 2,
    'msgType': message.msgType,
    'content包含/storage/chat/': message.content?.includes('/storage/chat/'),
    'fileUrl': message.fileUrl,
    'content': message.content,
    '将渲染': isImageMessage ? 'IMG标签' : 'P标签',
  });

  if (isSystem) {
    return (
      <div className="flex justify-start">
        <div className="max-w-[75%]">
          <div className="rounded-2xl rounded-tl-sm p-3 bg-[#252830] text-gray-100 shadow-lg">
            {isImageMessage ? (
              <img
                src={message.fileUrl || message.content}
                alt="图片"
                className="max-w-full rounded-lg cursor-pointer"
                onClick={() => window.open(message.fileUrl || message.content, '_blank')}
              />
            ) : (
              <p className="text-sm whitespace-pre-wrap break-words leading-relaxed">{message.content}</p>
            )}
          </div>
          <div className="text-xs mt-1.5 text-gray-600 px-2">
            客服 · {new Date(message.createdAt).toLocaleTimeString('zh-CN', {
              hour: '2-digit',
              minute: '2-digit',
            })}
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="flex justify-end">
      <div className="max-w-[75%]">
        <div className="rounded-2xl rounded-tr-sm p-3 bg-gradient-to-br from-[#3b82f6] to-[#2563eb] text-white shadow-lg">
          {isImageMessage ? (
            <img
              src={message.fileUrl || message.content}
              alt="图片"
              className="max-w-full rounded-lg cursor-pointer"
              onClick={() => window.open(message.fileUrl || message.content, '_blank')}
            />
          ) : (
            <p className="text-sm whitespace-pre-wrap break-words leading-relaxed">{message.content}</p>
          )}
        </div>
        <div className="text-xs mt-1.5 text-gray-600 text-right px-2">
          {new Date(message.createdAt).toLocaleTimeString('zh-CN', {
            hour: '2-digit',
            minute: '2-digit',
          })}
        </div>
      </div>
    </div>
  );
}

function MessageCircle({ className }: { className?: string }) {
  return (
    <svg
      className={className}
      fill="none"
      stroke="currentColor"
      viewBox="0 0 24 24"
    >
      <path
        strokeLinecap="round"
        strokeLinejoin="round"
        strokeWidth={2}
        d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"
      />
    </svg>
  );
}
