import request from '@/lib/request';

export interface Withdraw {
  id: number;
  user_id: number;
  type: 'usdt' | 'cny';
  amount: string;
  fee: string;
  actual_amount: string;
  status: number;
  address?: string;
  bank_name?: string;
  bank_account?: string;
  account_name?: string;
  reject_reason?: string;
  txid?: string;
  created_at: string;
  reviewed_at?: string;
}

// 提现列表
export const getWithdrawList = (params?: { page?: number; per_page?: number; status?: number }) => {
  return request.get('/admin/withdraw/list', { params });
};

// 提现详情
export const getWithdrawDetail = (id: number) => {
  return request.get(`/admin/withdraw/${id}`);
};

// 审核提现
export const reviewWithdraw = (id: number, data: { status: number; reject_reason?: string; txid?: string }) => {
  return request.post(`/admin/withdraw/${id}/review`, data);
};

// 提现统计
export const getWithdrawStats = () => {
  return request.get('/admin/withdraw/stats');
};
