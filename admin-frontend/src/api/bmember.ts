import request from '../lib/request';

// B端会员账户列表
export const getBMemberAccounts = (params: {
  b_merchant_id?: number;
  member_user_id?: string;
  status?: string;
  page?: number;
  per_page?: number;
}) => {
  return request.get('/admin/b-member/accounts', { params });
};

// B端会员账户详情
export const getBMemberAccountDetail = (id: number) => {
  return request.get(`/admin/b-member/accounts/${id}`);
};

// B端会员余额变动日志
export const getBMemberBalanceLogs = (accountId: number, params: {
  coin_type?: string;
  type?: string;
  page?: number;
  per_page?: number;
}) => {
  return request.get(`/admin/b-member/accounts/${accountId}/balance-logs`, { params });
};

// CNY充值记录列表
export const getBMemberDeposits = (params: {
  status?: string;
  coin_type?: string;
  b_merchant_id?: number;
  page?: number;
  per_page?: number;
}) => {
  return request.get('/admin/b-member/deposits', { params });
};

// CNY充值审核
export const reviewBMemberDeposit = (id: number, data: {
  approved: boolean;
  reject_reason?: string;
}) => {
  return request.post(`/admin/b-member/deposits/${id}/review`, data);
};

// CNY提现记录列表
export const getBMemberWithdrawals = (params: {
  status?: string;
  coin_type?: string;
  b_merchant_id?: number;
  page?: number;
  per_page?: number;
}) => {
  return request.get('/admin/b-member/withdrawals', { params });
};

// CNY提现审核
export const reviewBMemberWithdrawal = (id: number, data: {
  approved: boolean;
  reject_reason?: string;
}) => {
  return request.post(`/admin/b-member/withdrawals/${id}/review`, data);
};

// 完成CNY提现
export const completeBMemberWithdrawal = (id: number, data: {
  transfer_voucher?: string;
}) => {
  return request.post(`/admin/b-member/withdrawals/${id}/complete`, data);
};

// 冻结/解冻会员账户
export const toggleBMemberAccountStatus = (id: number, data: {
  status: 'active' | 'frozen' | 'disabled';
  reason?: string;
}) => {
  return request.post(`/admin/b-member/accounts/${id}/toggle-status`, data);
};

// 手动调整会员余额
export const adjustBMemberBalance = (id: number, data: {
  coin_type: 'usdt' | 'cny';
  amount: number;
  reason: string;
}) => {
  return request.post(`/admin/b-member/accounts/${id}/adjust-balance`, data);
};
