import api from '@/lib/api';
import type { ApiResponse, MemberAsset, PaginatedData } from '@/types';

// 资产变动记录
export interface AssetRecord {
  id: number;
  type: string;
  amount: string;
  balance: string;
  remark: string;
  createdAt: string;
}

// 获取会员资产
export async function getMemberAsset(): Promise<ApiResponse<MemberAsset>> {
  return api.get('/escrow/asset/balance');
}

// 获取资产变动记录
export async function getAssetRecords(params?: {
  page?: number;
  pageSize?: number;
}): Promise<ApiResponse<PaginatedData<AssetRecord>>> {
  return api.get('/escrow/asset/logs', { params });
}
