import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import api from '@/lib/api';
import type { EscrowOrder, PaginatedData } from '@/types';

// 获取订单列表
export function useOrders(status?: number) {
  return useQuery({
    queryKey: ['orders', status],
    queryFn: async () => {
      const response: any = await api.get('/escrow/order/list', {
        params: status !== undefined ? { status } : {},
      });
      return response.data || response;
    },
    refetchInterval: 15_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}

// 获取订单详情
export function useOrder(id: number) {
  return useQuery({
    queryKey: ['order', id],
    queryFn: async () => {
      const response: any = await api.get(`/escrow/order/${id}`);
      return response.data || response;
    },
    enabled: !!id,
    refetchInterval: 10_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: 'always',
    staleTime: 3000,
  });
}

// 确认付款
export function useConfirmPayment() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (params: { orderId: number; paymentProof?: string }) => {
      return api.post(`/escrow/order/${params.orderId}/confirm-paid`, {
        payment_proof: params.paymentProof,
      });
    },
    onSuccess: (_, params) => {
      queryClient.invalidateQueries({ queryKey: ['order', params.orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

// 释放 USDT
export function useReleaseUsdt() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async ({ orderId, payPassword }: { orderId: number; payPassword: string }) => {
      return api.post(`/escrow/order/${orderId}/release`, { pay_password: payPassword });
    },
    onSuccess: (_, { orderId }) => {
      queryClient.invalidateQueries({ queryKey: ['order', orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

// 取消订单
export function useCancelOrder() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (orderId: number) => {
      return api.post(`/escrow/order/${orderId}/cancel`);
    },
    onSuccess: (_, orderId) => {
      queryClient.invalidateQueries({ queryKey: ['order', orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

// 申请仲裁
export function useApplyArbitration() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (params: {
      orderId: number;
      reason: string;
    }) => {
      return api.post(`/escrow/order/${params.orderId}/arbitration`, {
        reason: params.reason,
      });
    },
    onSuccess: (_, params) => {
      queryClient.invalidateQueries({ queryKey: ['order', params.orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}

// 申诉未收到付款（承兑商/卖家使用）
export function useDisputeNotPaid() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (params: {
      orderId: number;
      reason?: string;
    }) => {
      return api.post(`/escrow/order/${params.orderId}/dispute-not-paid`, {
        reason: params.reason,
      });
    },
    onSuccess: (_, params) => {
      queryClient.invalidateQueries({ queryKey: ['order', params.orderId] });
      queryClient.invalidateQueries({ queryKey: ['orders'] });
    },
  });
}