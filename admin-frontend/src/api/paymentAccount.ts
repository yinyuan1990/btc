import request from '@/lib/request';

export interface PaymentAccount {
  id: number;
  account_type: number;
  account_name: string;
  account_number: string;
  bank_name?: string;
  qr_code_url?: string;
  daily_limit: string;
  status: number;
  created_at: string;
}

// 收款账户列表
export const getPaymentAccountList = (params?: { page?: number; per_page?: number }) => {
  return request.get('/admin/payment-account/list', { params });
};

// 创建收款账户
export const createPaymentAccount = (data: {
  account_type: number;
  account_name: string;
  account_number: string;
  bank_name?: string;
  qr_code_url?: string;
  daily_limit: string;
}) => {
  return request.post('/admin/payment-account/create', data);
};

// 更新收款账户
export const updatePaymentAccount = (id: number, data: Partial<PaymentAccount>) => {
  return request.put(`/admin/payment-account/${id}`, data);
};

// 启用/停用收款账户
export const togglePaymentAccountStatus = (id: number) => {
  return request.post(`/admin/payment-account/${id}/toggle-status`);
};

// 删除收款账户
export const deletePaymentAccount = (id: number) => {
  return request.delete(`/admin/payment-account/${id}`);
};
