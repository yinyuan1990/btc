import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';

interface MemberAsset {
  usdtBalance: string;
  usdtFrozen: string;
  usdtAvailable: string;
  cnyBalance: string;
  cnyFrozen: string;
  cnyAvailable: string;
}

interface AssetRecord {
  id: number;
  type: number; // 1=收入 2=支出
  amount: string;
  currency: string; // USDT/CNY
  reason: string;
  createdAt: string;
}

// 获取资产信息
export function useAsset() {
  return useQuery({
    queryKey: ['asset'],
    queryFn: async () => {
      const response = await api.get<{ data: MemberAsset }>('/escrow/asset/balance');
      return response.data.data;
    },
  });
}

// 获取资产明细
export function useAssetRecords(page = 1, pageSize = 20) {
  return useQuery({
    queryKey: ['asset-records', page, pageSize],
    queryFn: async () => {
      const response = await api.get<{ data: { list: AssetRecord[]; total: number } }>(
        '/escrow/asset/logs',
        {
          params: { page, pageSize },
        }
      );
      return response.data.data;
    },
  });
}
