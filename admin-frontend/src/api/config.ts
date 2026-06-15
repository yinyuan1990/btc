import request from '@/lib/request';

// 保证金配置
export const getDepositConfig = () => {
  return request.get('/admin/config/deposit');
};

export const updateDepositConfig = (data: any) => {
  return request.post('/admin/config/deposit', data);
};

// 汇率配置
export const getRateConfig = () => {
  return request.get('/admin/config/rate');
};

export const updateRateConfig = (data: any) => {
  return request.post('/admin/config/rate', data);
};

export const testRateConnection = () => {
  return request.post('/admin/config/rate/test');
};

// 订单配置
export const getOrderConfig = () => {
  return request.get('/admin/config/order');
};

export const updateOrderConfig = (data: any) => {
  return request.post('/admin/config/order', data);
};

// 手续费配置
export const getFeeConfig = () => {
  return request.get('/admin/config/fee');
};

export const updateFeeConfig = (data: any) => {
  return request.post('/admin/config/fee', data);
};

// 利润分配配置
export const getProfitShareConfig = () => {
  return request.get('/admin/config/profit-share');
};

export const updateProfitShareConfig = (data: any) => {
  return request.post('/admin/config/profit-share', data);
};

// 客服配置
export const getCustomerServiceConfig = () => {
  return request.get('/admin/config/customer-service');
};

export const updateCustomerServiceConfig = (data: any) => {
  return request.post('/admin/config/customer-service', data);
};

// 配置历史
export const getConfigHistory = (params: { page: number; page_size: number; type?: string }) => {
  return request.get('/admin/config/history', { params });
};

export const rollbackConfig = (id: number) => {
  return request.post(`/admin/config/history/${id}/rollback`);
};

// 新手指南配置
export const getGuideFileConfig = () => {
  return request.get('/admin/config/guide-file');
};

export const updateGuideFileConfig = (data: any) => {
  return request.post('/admin/config/guide-file', data);
};

export const uploadFile = (formData: FormData) => {
  return request.post('/admin/upload/file', formData, {
    headers: { 'Content-Type': 'multipart/form-data' },
  });
};
