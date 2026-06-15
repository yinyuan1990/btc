import request from '@/lib/request';

export interface Arbitration {
  id: number;
  order_no: string;
  order_type: number;
  usdt_amount: string;
  cny_amount: string;
  status: number;
  is_arbitrated: boolean;
  arbitration_reason?: string;
  arbitration_admin_id?: number;
  member?: { user_id: number; username: string; phone: string };
  merchant?: { user?: { user_id: number; username: string; phone: string } };
  created_at: string;
  updated_at: string;
}

// 仲裁列表
export const getArbitrationList = (params?: { page?: number; per_page?: number; tab?: string }) => {
  return request.get('/admin/arbitration/list', { params });
};

// 仲裁详情
export const getArbitrationDetail = (id: number) => {
  return request.get(`/admin/arbitration/${id}`);
};

// 执行仲裁
export const executeArbitration = (id: number, data: { reason: string; release_to_merchant: boolean }) => {
  return request.post(`/admin/arbitration/${id}/execute`, data);
};

// 仲裁统计
export const getArbitrationStats = () => {
  return request.get('/admin/arbitration/stats');
};
