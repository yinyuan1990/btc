import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import api from '@/lib/api';
import type { MerchantListing, ExchangeRate } from '@/types';

// 获取汇率
export function useExchangeRate() {
  return useQuery({
    queryKey: ['exchange-rate'],
    queryFn: async () => {
      try {
        const response = await api.get('/escrow/rate/okx');
        // axios拦截器已经返回了response.data，所以这里response就是{code, message, data}
        return response.data || {
          baseRate: '7.25',
          floatRate: '0.005',
          finalRate: '7.29',
          updatedAt: new Date().toISOString(),
        };
      } catch (error) {
        console.error('[useExchangeRate] 获取汇率失败:', error);
        return {
          baseRate: '7.25',
          floatRate: '0.005',
          finalRate: '7.29',
          updatedAt: new Date().toISOString(),
        };
      }
    },
    refetchInterval: 30000, // 每30秒刷新一次
  });
}

// 获取挂单列表
export function useListings(type: 1 | 2) {
  return useQuery({
    queryKey: ['listings', type],
    queryFn: async () => {
      try {
        const response = await api.get('/escrow/listing/list', {
          params: { type },
        });
        return response.data?.list || [];
      } catch (error) {
        console.error('[useListings] 获取挂单列表失败:', error);
        return [];
      }
    },
    refetchInterval: 10000, // 每10秒刷新一次
  });
}

// 获取挂单详情
export function useListing(id: number) {
  return useQuery({
    queryKey: ['listing', id],
    queryFn: async () => {
      try {
        const response = await api.get(`/escrow/listing/${id}`);
        return response.data;
      } catch (error) {
        console.error('[useListing] 获取挂单详情失败:', error);
        return null;
      }
    },
    enabled: !!id,
  });
}

// 创建订单
export function useCreateOrder() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (params: {
      listingId: number;
      usdtAmount: string;
    }) => {
      const response = await api.post('/escrow/order/create', params);
      return response.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['orders'] });
      queryClient.invalidateQueries({ queryKey: ['listings'] });
    },
  });
}
