import request from '../lib/request';

export interface ForexPlatform {
  id: number;
  name: string;
  appid: string;
  secret?: string;
  callback_url: string;
  wallet_address: string;
  tron_address?: string;
  pool_balance?: string;
  total_deposited?: string;
  ip_whitelist: string[];
  login_account?: string;
  status: number;
  created_at: string;
}

export const getForexPlatformList = (params: any) => {
  return request.get('/admin/forex-platform/list', { params });
};

export const createForexPlatform = (data: any) => {
  return request.post('/admin/forex-platform/create', data);
};

export const updateForexPlatform = (id: number, data: any) => {
  return request.put(`/admin/forex-platform/${id}`, data);
};

export const toggleForexPlatformStatus = (id: number) => {
  return request.post(`/admin/forex-platform/${id}/toggle-status`);
};

export const resetForexPlatformSecret = (id: number) => {
  return request.post(`/admin/forex-platform/${id}/reset-secret`);
};

export const resetForexLoginPassword = (id: number) => {
  return request.post(`/admin/forex-platform/${id}/reset-login-password`);
};

export const getForexPlatformDetail = (id: number) => {
  return request.get(`/admin/forex-platform/${id}`);
};

export const depositToForexPool = (id: number, amount: string) => {
  return request.post(`/admin/forex-platform/${id}/deposit-pool`, { amount }, {
    timeout: 120000,
  });
};

export const getForexPoolInfo = (id: number) => {
  return request.get(`/admin/forex-platform/${id}/pool-info`);
};

export const getForexReconciliation = (id: number, params?: any) => {
  return request.get(`/admin/forex-platform/${id}/reconciliation`, { params });
};

export const getForexReconciliationSummary = (params?: any) => {
  return request.get(`/admin/forex-platform/reconciliation-summary`, { params });
};

export const getForexWithdrawList = (params: any) => {
  return request.get('/admin/forex-withdraw/list', { params });
};

export const approveForexWithdraw = (id: number, data?: any) => {
  return request.post(`/admin/forex-withdraw/${id}/approve`, data, { timeout: 120000 });
};

export const rejectForexWithdraw = (id: number, data?: any) => {
  return request.post(`/admin/forex-withdraw/${id}/reject`, data);
};

export const updateForexWithdrawFee = (id: number, withdraw_fee: number) => {
  return request.post(`/admin/forex-platform/${id}/withdraw-fee`, { withdraw_fee });
};
