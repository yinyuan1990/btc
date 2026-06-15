'use client';

import { useState, useRef, useEffect } from 'react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { useToast } from '@/components/ui/use-toast';
import { Send, Image as ImageIcon, X } from 'lucide-react';
import api from '@/lib/api';
import type { CustomerServiceTicket, CustomerServiceMessage } from '@/types';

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

interface TicketDetailDialogProps {
  ticket: CustomerServiceTicket | null;
  open: boolean;
  onOpenChange: (open: boolean) => void;
}

export function TicketDetailDialog({ ticket, open, onOpenChange }: TicketDetailDialogProps) {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [message, setMessage] = useState('');
  const [images, setImages] = useState<File[]>([]);
  const messagesEndRef = useRef<HTMLDivElement>(null);
  const imageInputRef = useRef<HTMLInputElement>(null);

  const { data: messagesResponse } = useQuery({
    queryKey: ['ticket-messages', ticket?.id],
    queryFn: async () => {
      if (!ticket?.id) return { data: [] };
      const response = await api.get<{ code: number; data: CustomerServiceMessage[] }>(
        `/escrow/customer-service/ticket/${ticket.id}/messages`
      );
      return response;
    },
    enabled: !!ticket?.id && open,
    refetchInterval: 5000,
  });

  const messages = (messagesResponse as any)?.data || [];

  const sendMessage = useMutation({
    mutationFn: async (params: { content: string; msgType: number }) => {
      return api.post(`/escrow/customer-service/ticket/${ticket?.id}/reply`, {
        msg_type: params.msgType,
        content: params.content,
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['ticket-messages', ticket?.id] });
      setMessage('');
      setImages([]);
    },
    onError: () => {
      toast({
        title: '发送失败',
        description: '请稍后重试',
        variant: 'destructive',
      });
    },
  });

  useEffect(() => {
    messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages]);

  const handleSend = () => {
    if (!message.trim() && images.length === 0) return;

    if (images.length > 0) {
      toast({
        title: '暂不支持在工单中直接上传图片',
        description: '如需提供截图，请先提交工单，客服会告诉你补充材料的方式',
        variant: 'destructive',
      });
      return;
    }

    sendMessage.mutate({
      content: message,
      msgType: 1,
    });
  };

  const handleImageSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(e.target.files || []);
    if (files.length + images.length > 3) {
      toast({
        title: '最多上传3张图片',
        variant: 'destructive',
      });
      return;
    }
    setImages([...images, ...files]);
  };

  const removeImage = (index: number) => {
    setImages(images.filter((_, i) => i !== index));
  };

  if (!ticket) return null;

  const statusInfo = TICKET_STATUS_MAP[ticket.status as keyof typeof TICKET_STATUS_MAP];
  const issueTypeLabel = ISSUE_TYPES.find((t) => t.value === ticket.issueType)?.label || ticket.issueType;

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-w-2xl h-[80vh] bg-[#1a1d26] border-gray-800 text-white p-0 flex flex-col">
        <DialogHeader className="px-6 py-4 border-b border-gray-800">
          <div className="flex items-start justify-between">
            <div className="flex-1">
              <DialogTitle className="text-white text-lg mb-2">{ticket.title}</DialogTitle>
              <div className="flex items-center gap-2 text-sm">
                <span className="text-gray-400">工单号: {ticket.ticketNo || `#${ticket.id}`}</span>
                <span className="text-gray-600">|</span>
                <span className="px-2 py-0.5 bg-[#252830] rounded text-gray-300">{issueTypeLabel}</span>
                {ticket.orderId && (
                  <>
                    <span className="text-gray-600">|</span>
                    <span className="px-2 py-0.5 bg-[#252830] rounded text-gray-300">订单 #{ticket.orderId}</span>
                  </>
                )}
              </div>
            </div>
            <Badge className={`${statusInfo.color} border ml-4`}>{statusInfo.label}</Badge>
          </div>
        </DialogHeader>

        <div className="px-6 py-4 border-b border-gray-800 bg-[#0f1116]">
          <div className="text-sm text-gray-400 mb-2">问题描述</div>
          <div className="text-gray-200 whitespace-pre-wrap">{ticket.content}</div>
          {ticket.images && ticket.images.length > 0 && (
            <div className="flex gap-2 mt-3 flex-wrap">
              {ticket.images.map((img, index) => (
                <img
                  key={index}
                  src={img}
                  alt={`附件${index + 1}`}
                  className="w-20 h-20 object-cover rounded-lg cursor-pointer border border-gray-700"
                  onClick={() => window.open(img, '_blank')}
                />
              ))}
            </div>
          )}
          <div className="text-xs text-gray-600 mt-3">
            创建时间: {new Date(ticket.createdAt).toLocaleString('zh-CN')}
          </div>
        </div>

        <div className="flex-1 overflow-y-auto px-6 py-4 space-y-3">
          {messages.length > 0 ? (
            messages.map((msg: CustomerServiceMessage) => (
              <MessageBubble key={msg.id} message={msg} />
            ))
          ) : (
            <div className="text-center text-gray-500 py-8">
              <p className="text-sm">暂无回复</p>
              <p className="text-xs mt-1 opacity-70">客服将在 10 分钟内回复</p>
            </div>
          )}
          <div ref={messagesEndRef} />
        </div>

        {images.length > 0 && (
          <div className="px-6 pb-2">
            <div className="flex gap-2 flex-wrap">
              {images.map((file, index) => (
                <div
                  key={index}
                  className="relative w-16 h-16 rounded-lg overflow-hidden bg-[#252830] border border-gray-700"
                >
                  <img src={URL.createObjectURL(file)} alt="preview" className="w-full h-full object-cover" />
                  <button
                    onClick={() => removeImage(index)}
                    className="absolute -top-1 -right-1 bg-red-500 text-white rounded-full w-5 h-5 flex items-center justify-center text-xs"
                  >
                    <X className="h-3 w-3" />
                  </button>
                </div>
              ))}
            </div>
          </div>
        )}

        {ticket.status !== 2 && ticket.status !== 3 && (
          <div className="border-t border-gray-800 p-4 bg-[#0f1116]">
            <div className="flex gap-2 items-end">
              <input
                ref={imageInputRef}
                type="file"
                accept="image/*"
                multiple
                className="hidden"
                onChange={handleImageSelect}
              />
              <Button
                variant="ghost"
                size="icon"
                onClick={() => imageInputRef.current?.click()}
                className="text-gray-400 hover:text-gray-300 hover:bg-[#252830] shrink-0"
              >
                <ImageIcon className="h-5 w-5" />
              </Button>
              <Input
                value={message}
                onChange={(e) => setMessage(e.target.value)}
                onKeyPress={(e) => e.key === 'Enter' && !e.shiftKey && handleSend()}
                placeholder="补充说明..."
                disabled={sendMessage.isPending}
                className="flex-1 bg-[#252830] border-gray-700 text-white placeholder:text-gray-500 focus-visible:ring-[#3b82f6]"
              />
              <Button
                onClick={handleSend}
                disabled={(!message.trim() && images.length === 0) || sendMessage.isPending}
                size="lg"
                className="bg-[#3b82f6] hover:bg-[#2563eb] text-white shrink-0 h-10 px-6"
              >
                <Send className="h-4 w-4 mr-2" />
                发送
              </Button>
            </div>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

function MessageBubble({ message }: { message: CustomerServiceMessage }) {
  const isSystem = message.senderType === 3;

  if (isSystem) {
    return (
      <div className="flex justify-start">
        <div className="max-w-[75%]">
          <div className="rounded-2xl rounded-tl-sm p-3 bg-[#252830] text-gray-100 shadow-lg">
            {message.msgType === 1 ? (
              <p className="text-sm whitespace-pre-wrap break-words leading-relaxed">{message.content}</p>
            ) : message.msgType === 2 ? (
              <img
                src={message.fileUrl || message.content}
                alt="图片"
                className="max-w-full rounded-lg cursor-pointer"
                onClick={() => window.open(message.fileUrl || message.content, '_blank')}
              />
            ) : null}
          </div>
          <div className="text-xs mt-1.5 text-gray-600 px-2">
            客服 ·{' '}
            {new Date(message.createdAt).toLocaleTimeString('zh-CN', {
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
          {message.msgType === 1 ? (
            <p className="text-sm whitespace-pre-wrap break-words leading-relaxed">{message.content}</p>
          ) : message.msgType === 2 ? (
            <img
              src={message.fileUrl || message.content}
              alt="图片"
              className="max-w-full rounded-lg cursor-pointer"
              onClick={() => window.open(message.fileUrl || message.content, '_blank')}
            />
          ) : null}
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
