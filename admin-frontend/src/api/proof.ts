import request from '@/lib/request';

export interface Proof {
  id: number;
  order_id: number;
  uploader_id: number;
  file_url: string;
  status: number;
  review_reason?: string;
  created_at: string;
}

// 待审核凭证列表
export const getPendingProofs = (params?: { page?: number; per_page?: number }) => {
  return request.get('/admin/proof/pending', { params });
};

// 凭证详情
export const getProofDetail = (id: number) => {
  return request.get(`/admin/proof/${id}`);
};

// 审核凭证
export const reviewProof = (id: number, data: { status: number; reason?: string }) => {
  return request.post(`/admin/proof/${id}/review`, data);
};

// 凭证统计
export const getProofStats = () => {
  return request.get('/admin/proof/stats');
};
