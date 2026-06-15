import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  createBuyOrder,
  createSellOrder,
  getOrders,
  getOrderDetail,
  confirmPaid,
  releaseOrder,
  cancelOrder,
  applyArbitration,
  getChatMessages,
  sendMessage,
} from '@/lib/api/order';

export function useCreateBuyOrder() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: createBuyOrder,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

export function useCreateSellOrder() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: createSellOrder,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

export function useOrders(status?: number, page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['orders', status, page, pageSize],
    queryFn: async () => {
      try {
        const res = await getOrders({ status, page, pageSize });
        return res.data || { list: [], total: 0, page, pageSize };
      } catch (error) {
        console.error('[useOrders] 获取订单列表失败:', error);
        return { list: [], total: 0, page, pageSize };
      }
    },
    refetchInterval: 15_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}

export function useOrderDetail(id: number) {
  return useQuery({
    queryKey: ['order', id],
    queryFn: async () => {
      try {
        const res = await getOrderDetail(id);
        return res.data || null;
      } catch (error) {
        console.error('[useOrderDetail] 获取订单详情失败:', error);
        return null;
      }
    },
    enabled: !!id,
    refetchInterval: 10_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: 'always',
    staleTime: 3000,
  });
}

export function useConfirmPaid() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: confirmPaid,
    onSuccess: (_, orderId) => {
      queryClient.invalidateQueries({ queryKey: ['order', orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

export function useReleaseOrder() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: releaseOrder,
    onSuccess: (_, orderId) => {
      queryClient.invalidateQueries({ queryKey: ['order', orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

export function useCancelOrder() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: cancelOrder,
    onSuccess: (_, orderId) => {
      queryClient.invalidateQueries({ queryKey: ['order', orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

export function useApplyArbitration() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: applyArbitration,
    onSuccess: (_, orderId) => {
      queryClient.invalidateQueries({ queryKey: ['order', orderId] });
    },
  });
}

export function useChatMessages(orderId: number) {
  return useQuery({
    queryKey: ['chatMessages', orderId],
    queryFn: async () => {
      try {
        const res = await getChatMessages(orderId);
        return res.data || [];
      } catch (error) {
        console.error('[useChatMessages] 获取聊天消息失败:', error);
        return [];
      }
    },
    enabled: !!orderId,
    refetchInterval: 10_000,
    refetchIntervalInBackground: false,
  });
}

export function useSendMessage(orderId: number) {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (data: { content: string; msgType: number; fileUrl?: string }) =>
      sendMessage(orderId, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['chatMessages', orderId] });
    },
  });
}
