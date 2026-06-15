import request from '../lib/request';

export interface BMerchant {
  id: number;
  merchant_no: string;
  merchant_name: string;
  email: string;
  phone: string;
  website?: string;
  whatsapp?: string;
  telegram?: string;
  buy_fee_rate: number;
  sell_fee_rate: number;
  status: number;
  created_at: string;
}

export interface BMerchantApiConfig {
  merchant_id: number;
  api_key: string;
  api_secret: string;
  ip_whitelist: string;
  rate_limit: number;
  signature_method: string;
  status: number;
}

// 获取商户列表
export const getBMerchantList = (params: any) => {
  return request.get('/admin/b-merchant/list', { params });
};

// 创建商户
export const createBMerchant = (data: any) => {
  return request.post('/admin/b-merchant/create', data);
};

// 更新商户
export const updateBMerchant = (id: number, data: any) => {
  return request.put(`/admin/b-merchant/${id}`, data);
};

// 启用/禁用商户
export const toggleBMerchantStatus = (id: number) => {
  return request.post(`/admin/b-merchant/${id}/toggle-status`);
};

// 获取API配置
export const getBMerchantApiConfig = (id: number) => {
  return request.get(`/admin/b-merchant/${id}/api-config`);
};

// 更新API配置
export const updateBMerchantApiConfig = (id: number, data: any) => {
  return request.post(`/admin/b-merchant/${id}/api-config`, data);
};

// 重置API密钥
export const resetBMerchantApiKey = (id: number) => {
  return request.post(`/admin/b-merchant/${id}/reset-api-key`);
};
