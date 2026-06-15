import { useQuery } from '@tanstack/react-query';
import { getExchangeRate, getSellListings, getBuyListings, getListingDetail } from '@/lib/api/market';

export function useExchangeRate() {
  return useQuery({
    queryKey: ['exchangeRate'],
    queryFn: async () => {
      const res = await getExchangeRate();
      return res.data;
    },
    refetchInterval: 60 * 1000, // 每分钟刷新
  });
}

export function useSellListings(page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['sellListings', page, pageSize],
    queryFn: async () => {
      const res = await getSellListings({ page, pageSize });
      return res.data;
    },
  });
}

export function useBuyListings(page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['buyListings', page, pageSize],
    queryFn: async () => {
      const res = await getBuyListings({ page, pageSize });
      return res.data;
    },
  });
}

export function useListingDetail(id: number) {
  return useQuery({
    queryKey: ['listing', id],
    queryFn: async () => {
      const res = await getListingDetail(id);
      return res.data;
    },
    enabled: !!id,
  });
}
