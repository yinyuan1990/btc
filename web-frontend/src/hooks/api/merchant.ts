import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import api from '@/lib/api';

interface MerchantInfo {
  id: number;
  userId: number;
  depositAmount: string;
  depositFrozen: string;
  depositAvailable: string;
  totalTradeCount: number;
  totalTradeAmount: string;
  status: number;
  /** 申请时绑定的 TRON 钱包（结算用），充值可默认作为付款地址 */
  walletAddress?: string;
}

interface MerchantListing {
  id: number;
  merchantId: number;
  type: 1 | 2;
  paymentMethod: string;
  price: string;
  minAmount: string;
  maxAmount: string;
  availableAmount: string;
  status: number;
  createdAt: string;
}

// 获取承兑商信息（切换tab时自动刷新）
export function useMerchantInfo() {
  return useQuery({
    queryKey: ['merchant-info'],
    queryFn: async () => {
      const response = await api.get<{ data: MerchantInfo }>('/escrow/merchant/info');
      return response.data;
    },
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}

// 获取承兑商挂单列表
export function useMerchantListings() {
  return useQuery({
    queryKey: ['merchant-listings'],
    queryFn: async () => {
      const response = await api.get<ApiResponse<MerchantListing[]>>('/escrow/merchant/listings');
      return response.data;
    },
  });
}

// 获取承兑商全局开关状态
export function useMerchantGlobalSwitch() {
  return useQuery({
    queryKey: ['merchant-global-switch'],
    queryFn: async () => {
      const response = await api.get<ApiResponse<{ status: number }>>('/escrow/merchant/global-switch');
      return response.data;
    },
  });
}

// 切换承兑商全局开关
export function useToggleMerchantGlobalSwitch() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (status: 0 | 1) => {
      return api.post('/escrow/merchant/global-switch', { status });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-global-switch'] });
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

// 创建挂单
export function useCreateListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (params: {
      type: 1 | 2;
      payment_method: string;
      price: string;
      min_amount: string;
      max_amount: string;
    }) => {
      return api.post('/escrow/merchant/listing/create', params);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

// 更新挂单
export function useUpdateListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (params: {
      id: number;
      payment_method?: string;
      price?: string;
      min_amount?: string;
      max_amount?: string;
      status?: number;
    }) => {
      const { id, ...data } = params;
      return api.put(`/escrow/merchant/listing/${id}`, data);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

// 删除挂单
export function useDeleteListing() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (id: number) => {
      return api.delete(`/escrow/merchant/listing/${id}`);
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

// 缴纳保证金
export function useDepositMargin() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (amount: string) => {
      return api.post('/escrow/merchant/deposit', { amount });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-info'] });
    },
  });
}

// 退还保证金
export function useWithdrawMargin() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (amount: string) => {
      return api.post('/escrow/merchant/withdraw-request', { amount });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-info'] });
    },
  });
}

// 获取承兑商订单
export function useMerchantOrders(status?: number) {
  return useQuery({
    queryKey: ['merchant-orders', status],
    queryFn: async () => {
      const response = await api.get('/escrow/order/list', {
        params: { 
          role: 'merchant',
          ...(status !== undefined ? { status } : {})
        },
      });
      return response.data.data;
    },
    refetchInterval: 15_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}
