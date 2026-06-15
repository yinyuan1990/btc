import request from '@/lib/request';

// 获取当前汇率配置
export const getCurrentRateConfig = () => {
  return request.get('/admin/rate-config/current');
};

// 获取汇率配置历史
export const getRateConfigHistory = (params: { page?: number; per_page?: number }) => {
  return request.get('/admin/rate-config/history', { params });
};

// 保存汇率配置
export const saveRateConfig = (data: {
  base_rate: number;
  buy_float_rate: number;
  sell_float_rate: number;
  c2c_buy_float_rate?: number;
  c2c_sell_float_rate?: number;
  effective_at?: string;
}) => {
  return request.post('/admin/rate-config/save', data);
};

// 刷新汇率缓存
export const refreshRateCache = () => {
  return request.post('/admin/rate-config/refresh');
};

// 获取承兑商专属汇率列表
export const getMerchantRates = (params: {
  page?: number;
  per_page?: number;
  merchant_id?: number;
  payment_method?: string;
}) => {
  return request.get('/admin/rate-config/merchant', { params });
};

// 保存承兑商专属汇率
export const saveMerchantRate = (data: {
  merchant_id: number;
  payment_method?: string;
  buy_rate?: number;
  sell_rate?: number;
  status?: number;
}) => {
  return request.post('/admin/rate-config/merchant', data);
};

// 删除承兑商专属汇率
export const deleteMerchantRate = (id: number) => {
  return request.delete(`/admin/rate-config/merchant/${id}`);
};

// 获取自动汇率设置
export const getAutoRateSetting = () => {
  return request.get('/admin/rate-config/auto-setting');
};

// 保存自动汇率设置
export const saveAutoRateSetting = (data: { enabled: boolean; platform: string }) => {
  return request.post('/admin/rate-config/auto-setting', data);
};

// 手动拉取最新汇率
export const fetchAutoRate = (platform?: string) => {
  return request.post('/admin/rate-config/fetch-auto', { platform: platform || 'okx' });
};
