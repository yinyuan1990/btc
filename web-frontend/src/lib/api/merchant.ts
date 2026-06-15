import api from '@/lib/api';
import type { ApiResponse, MerchantListing, PaginatedData, PaymentMethod } from '@/types';

// 承兑商信息
export interface MerchantInfo {
  id: number;
  userId: number;
  status: number;
  depositAmount: string;
  frozenAmount: string;
  availableAmount: string;
  totalTradeCount: number;
  totalTradeAmount: string;
}

// 获取承兑商信息
export async function getMerchantInfo(): Promise<ApiResponse<MerchantInfo>> {
  return api.get('/merchant/info');
}

// 获取我的挂单列表
export async function getMyListings(params?: {
  status?: number;
  page?: number;
  pageSize?: number;
}): Promise<ApiResponse<PaginatedData<MerchantListing>>> {
  return api.get('/escrow/merchant/listings', { params });
}

// 创建挂单
export async function createListing(data: {
  type: 1 | 2;
  payment_method: 'bank' | 'alipay' | 'wechat';
  price: string;
  minAmount: string;
  maxAmount: string;
  totalAmount: string;
}): Promise<ApiResponse<MerchantListing>> {
  const payload = {
    type: data.type,
    payment_method: data.payment_method,
    price: data.price,
    min_amount: data.minAmount,
    max_amount: data.maxAmount,
    available_amount: data.totalAmount,
  };
  console.log('[createListing] Sending payload:', payload);
  return api.post('/escrow/merchant/listing/create', payload);
}

// 更新挂单
export async function updateListing(id: number, data: {
  payment_method?: 'bank' | 'alipay' | 'wechat';
  price?: string;
  minAmount?: string;
  maxAmount?: string;
  status?: number;
}): Promise<ApiResponse<MerchantListing>> {
  const payload: any = {};
  if (data.payment_method) payload.payment_method = data.payment_method;
  if (data.price) payload.price = data.price;
  if (data.minAmount) payload.min_amount = data.minAmount;
  if (data.maxAmount) payload.max_amount = data.maxAmount;
  if (data.status !== undefined) payload.status = data.status;
  return api.put(`/escrow/merchant/listing/${id}`, payload);
}

// 停用挂单
export async function disableListing(id: number): Promise<ApiResponse> {
  return api.post(`/escrow/merchant/listing/${id}/deactivate`);
}

// 删除挂单
export async function deleteListing(id: number): Promise<ApiResponse> {
  return api.delete(`/escrow/merchant/listing/${id}`);
}

// 获取收款方式
export async function getPaymentMethods(): Promise<ApiResponse<PaymentMethod[]>> {
  return api.get('/merchant/payment-methods');
}

// 添加收款方式
export async function addPaymentMethod(data: PaymentMethod): Promise<ApiResponse<PaymentMethod>> {
  return api.post('/merchant/payment-method', data);
}

// 缴纳保证金
export async function depositMargin(amount: string): Promise<ApiResponse> {
  return api.post('/merchant/deposit', { amount });
}

// 申请退还保证金
export async function withdrawMargin(amount: string): Promise<ApiResponse> {
  return api.post('/merchant/withdraw', { amount });
}

// 获取承兑商订单
export async function getMerchantOrders(params?: {
  status?: number;
  page?: number;
  pageSize?: number;
}): Promise<ApiResponse<PaginatedData<import('@/types').EscrowOrder>>> {
  return api.get('/merchant/orders', { params });
}
