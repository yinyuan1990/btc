import { useQuery } from '@tanstack/react-query';
import { getMemberAsset, getAssetRecords } from '@/lib/api/asset';

export function useMemberAsset() {
  return useQuery({
    queryKey: ['memberAsset'],
    queryFn: async () => {
      try {
        const res = await getMemberAsset();
        return res.data || {
          usdtBalance: '0.000000',
          usdtFrozen: '0.000000',
          usdtAvailable: '0.000000',
          cnyBalance: '0.00',
          cnyFrozen: '0.00',
          cnyAvailable: '0.00',
        };
      } catch (error) {
        console.error('[useMemberAsset] 获取资产失败:', error);
        return {
          usdtBalance: '0.000000',
          usdtFrozen: '0.000000',
          usdtAvailable: '0.000000',
          cnyBalance: '0.00',
          cnyFrozen: '0.00',
          cnyAvailable: '0.00',
        };
      }
    },
  });
}

export function useAssetRecords(page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['assetRecords', page, pageSize],
    queryFn: async () => {
      try {
        const res = await getAssetRecords({ page, pageSize });
        return res.data || { list: [], total: 0, page, pageSize };
      } catch (error) {
        console.error('[useAssetRecords] 获取资产记录失败:', error);
        return { list: [], total: 0, page, pageSize };
      }
    },
  });
}
