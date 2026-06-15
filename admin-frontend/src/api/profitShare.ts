import request from '@/lib/request';

export interface ProfitShareConfig {
  id: number;
  addresses: string[];
  rates: number[];
  created_at: string;
}

export interface ProfitShareLog {
  id: number;
  order_id: number;
  total_amount: string;
  addresses: string[];
  amounts: string[];
  created_at: string;
}

// 获取分润配置
export const getProfitShareConfig = () => {
  return request.get('/admin/profit-share/config');
};

// 设置分润配置
export const setProfitShareConfig = (data: { addresses: string[]; rates: number[] }) => {
  return request.post('/admin/profit-share/config', data);
};

// 分润统计
export const getProfitShareStats = () => {
  return request.get('/admin/profit-share/stats');
};

// 分润记录
export const getProfitShareLogs = (params?: { page?: number; per_page?: number }) => {
  return request.get('/admin/profit-share/logs', { params });
};
