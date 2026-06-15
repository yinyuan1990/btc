'use client';

import { useState, useRef, useEffect } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Button } from '@/components/ui/button';
import { MessageCircle, X, ChevronRight } from 'lucide-react';
import { CustomerServiceChat } from './customer-service-chat';
import api from '@/lib/api';
import type { CustomerServiceMessage } from '@/types';

export function CustomerServiceButton({ orderId }: { orderId?: string } = {}) {
  const [showChat, setShowChat] = useState(false);
  const [collapsed, setCollapsed] = useState(false);
  const [position, setPosition] = useState({ x: -1, y: -1 });
  const dragging = useRef(false);
  const offset = useRef({ x: 0, y: 0 });
  const btnRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    setPosition({
      x: window.innerWidth - 60,
      y: window.innerHeight - 160,
    });
  }, []);

  const { data: messagesResponse } = useQuery({
    queryKey: ['customer-service-messages-unread'],
    queryFn: async () => {
      const response = await api.get<{ code: number; data: CustomerServiceMessage[] }>('/escrow/customer-service/messages');
      return response;
    },
    refetchInterval: showChat ? false : 60_000,
    refetchIntervalInBackground: false,
    enabled: !showChat,
    staleTime: 30_000,
  });

  const messages = (messagesResponse as any)?.data || [];
  const unreadCount = messages.filter((m: CustomerServiceMessage) => !m.isRead && m.senderType === 3).length;

  const handlePointerDown = (e: React.PointerEvent) => {
    dragging.current = true;
    offset.current = {
      x: e.clientX - position.x,
      y: e.clientY - position.y,
    };
    (e.target as HTMLElement).setPointerCapture(e.pointerId);
  };

  const handlePointerMove = (e: React.PointerEvent) => {
    if (!dragging.current) return;
    setPosition({
      x: Math.max(0, Math.min(window.innerWidth - 48, e.clientX - offset.current.x)),
      y: Math.max(0, Math.min(window.innerHeight - 48, e.clientY - offset.current.y)),
    });
  };

  const handlePointerUp = () => {
    dragging.current = false;
  };

  if (position.x < 0) return null;

  return (
    <>
      {!showChat && (
        <div
          ref={btnRef}
          className="fixed z-50 touch-none select-none"
          style={{ left: position.x, top: position.y }}
          onPointerDown={handlePointerDown}
          onPointerMove={handlePointerMove}
          onPointerUp={handlePointerUp}
        >
          {collapsed ? (
            <button
              className="w-6 h-12 bg-blue-500/80 rounded-l-full flex items-center justify-center shadow-lg"
              onClick={() => setCollapsed(false)}
            >
              <ChevronRight className="h-4 w-4 text-white" />
            </button>
          ) : (
            <div className="flex items-center gap-1">
              <Button
                size="sm"
                className="relative rounded-full w-11 h-11 shadow-lg bg-gradient-to-br from-blue-500 to-blue-600 hover:from-blue-600 hover:to-blue-700 p-0"
                onClick={() => setShowChat(true)}
              >
                <MessageCircle className="h-5 w-5" />
                {unreadCount > 0 && (
                  <span className="absolute -top-1 -right-1 bg-red-500 text-white text-[10px] font-bold rounded-full min-w-[18px] h-[18px] flex items-center justify-center px-1 border border-white">
                    {unreadCount > 99 ? '99+' : unreadCount}
                  </span>
                )}
              </Button>
              <button
                className="w-5 h-5 rounded-full bg-gray-400/80 flex items-center justify-center"
                onClick={() => setCollapsed(true)}
              >
                <X className="h-3 w-3 text-white" />
              </button>
            </div>
          )}
        </div>
      )}

      {showChat && (
        <div className="fixed bottom-0 right-0 z-50 w-full sm:w-[380px] h-[70vh] sm:h-[600px] sm:bottom-4 sm:right-4 bg-[#1a1d26] rounded-t-2xl sm:rounded-2xl shadow-2xl border border-gray-800 flex flex-col overflow-hidden">
          <div className="bg-gradient-to-r from-blue-500 to-blue-600 text-white p-3 flex items-center justify-between">
            <div className="flex items-center gap-2">
              <div className="w-8 h-8 bg-white/20 rounded-full flex items-center justify-center">
                <MessageCircle className="h-4 w-4" />
              </div>
              <div>
                <div className="font-semibold text-sm">在线客服</div>
                <div className="text-[10px] text-blue-100">在线 · 7×24小时</div>
              </div>
            </div>
            <Button
              variant="ghost"
              size="icon"
              className="text-white hover:bg-white/20 rounded-full h-8 w-8"
              onClick={() => setShowChat(false)}
            >
              <X className="h-4 w-4" />
            </Button>
          </div>
          <div className="flex-1 min-h-0 flex flex-col overflow-hidden">
            <CustomerServiceChat orderId={orderId} />
          </div>
        </div>
      )}
    </>
  );
}
