import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
  getMerchantInfo,
  getMyListings,
  createListing,
  updateListing,
  disableListing,
  deleteListing,
  depositMargin,
  withdrawMargin,
  getMerchantOrders,
} from '@/lib/api/merchant';

export function useMerchantInfo() {
  return useQuery({
    queryKey: ['merchantInfo'],
    queryFn: async () => {
      const res = await getMerchantInfo();
      return res.data;
    },
    refetchOnWindowFocus: 'always',
    staleTime: 5000,
  });
}

export function useMyListings(status?: number, page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['myListings', status, page, pageSize],
    queryFn: async () => {
      const res = await getMyListings({ status, page, pageSize });
      return res.data;
    },
  });
}

export function useCreateListing() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: createListing,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

export function useUpdateListing() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, data }: { id: number; data: Parameters<typeof updateListing>[1] }) =>
      updateListing(id, data),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

export function useDisableListing() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: disableListing,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

export function useDeleteListing() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: deleteListing,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

export function useMerchantGlobalSwitch() {
  return useQuery({
    queryKey: ['merchantGlobalSwitch'],
    queryFn: async () => {
      const res = await fetch('/api/escrow/merchant/global-switch', {
        headers: {
          'Authorization': `Bearer ${localStorage.getItem('auth-token')}`,
        },
      });
      const data = await res.json();
      return data.data;
    },
  });
}

export function useToggleMerchantGlobalSwitch() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (status: 0 | 1) => {
      const res = await fetch('/api/escrow/merchant/global-switch', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': `Bearer ${localStorage.getItem('auth-token')}`,
        },
        body: JSON.stringify({ status }),
      });
      return res.json();
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchantGlobalSwitch'] });
      queryClient.invalidateQueries({ queryKey: ['merchant-listings'] });
    },
  });
}

export function useDepositMargin() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: depositMargin,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchantInfo'] });
    },
  });
}

export function useWithdrawMargin() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: withdrawMargin,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchantInfo'] });
    },
  });
}

export function useMerchantOrders(status?: number, page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['merchantOrders', status, page, pageSize],
    queryFn: async () => {
      const res = await getMerchantOrders({ status, page, pageSize });
      return res.data;
    },
  });
}
