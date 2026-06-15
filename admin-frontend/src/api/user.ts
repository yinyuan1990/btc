import request from '@/lib/request';

// 获取用户列表
export const getUserList = (params: {
  page: number;
  page_size: number;
  type?: 'all' | 'member' | 'merchant';
  status?: 'all' | 'normal' | 'frozen';
  kyc_status?: 'all' | 'unverified' | 'verified' | 'pending';
  keyword?: string;
  start_date?: string;
  end_date?: string;
}) => {
  return request.get('/admin/users', { params });
};

// 获取用户详情
export const getUserDetail = (id: number) => {
  return request.get(`/admin/users/${id}`);
};

// 冻结用户（有期限）
export const freezeUser = (id: number, reason: string, days: number) => {
  return request.post(`/admin/users/${id}/freeze`, { reason, days });
};

// 封禁用户（永久）
export const banUser = (id: number, reason: string) => {
  return request.post(`/admin/users/${id}/ban`, { reason });
};

// 解封用户
export const unfreezeUser = (id: number) => {
  return request.post(`/admin/users/${id}/unfreeze`);
};

// 获取待审核承兑商列表
export const getPendingMerchants = (params: { page: number; page_size: number }) => {
  return request.get('/admin/merchants/pending', { params });
};

// 审核承兑商通过
export const approveMerchant = (id: number) => {
  return request.post(`/admin/merchants/${id}/approve`);
};

// 审核承兑商拒绝
export const rejectMerchant = (id: number, reason: string) => {
  return request.post(`/admin/merchants/${id}/reject`, { reason });
};

// 获取KYC列表
export const getPendingKYC = (params: { page: number; page_size: number; status?: string }) => {
  return request.get('/admin/kyc/pending', { params });
};

// 审核KYC通过
export const approveKYC = (id: number) => {
  return request.post(`/admin/kyc/${id}/approve`);
};

// 审核KYC拒绝
export const rejectKYC = (id: number, reason: string) => {
  return request.post(`/admin/kyc/${id}/reject`, { reason });
};

// 导出用户列表
export const exportUsers = (params: { type?: string; status?: string }) => {
  return request.get('/admin/users/export', { params, responseType: 'blob' });
};
