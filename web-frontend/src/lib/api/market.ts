import api from '@/lib/api';
import type { ApiResponse, ExchangeRate, MerchantListing, PaginatedData } from '@/types';

// 获取汇率
export async function getExchangeRate(): Promise<ApiResponse<ExchangeRate>> {
  return api.get('/escrow/rate/okx');
}

// 获取卖出挂单列表（会员买入时看）
export async function getSellListings(params?: {
  page?: number;
  pageSize?: number;
}): Promise<ApiResponse<PaginatedData<MerchantListing>>> {
  return api.get('/escrow/listing/list', { 
    params: { ...params, type: 2 } // 2=卖出
  });
}

// 获取买入挂单列表（会员卖出时看）
export async function getBuyListings(params?: {
  page?: number;
  pageSize?: number;
}): Promise<ApiResponse<PaginatedData<MerchantListing>>> {
  return api.get('/escrow/listing/list', { 
    params: { ...params, type: 1 } // 1=买入
  });
}

// 获取挂单详情
export async function getListingDetail(id: number): Promise<ApiResponse<MerchantListing>> {
  return api.get(`/escrow/listing/${id}`);
}
