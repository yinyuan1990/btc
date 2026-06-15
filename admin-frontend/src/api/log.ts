import request from '@/lib/request';

// 获取操作日志列表
export const getLogList = (params: {
  page: number;
  page_size: number;
  admin_id?: number;
  type?: string;
  start_date?: string;
  end_date?: string;
  keyword?: string;
}) => {
  return request.get('/admin/logs', { params });
};

// 获取操作日志详情
export const getLogDetail = (id: number) => {
  return request.get(`/admin/logs/${id}`);
};

// 导出操作日志
export const exportLogs = (params: {
  admin_id?: number;
  type?: string;
  start_date?: string;
  end_date?: string;
}) => {
  return request.get('/admin/logs/export', { params, responseType: 'blob' });
};

// 获取用户相关的操作日志
export const getUserLogs = (params: {
  user_id: number;
  page: number;
  page_size: number;
}) => {
  return request.get('/admin/logs', { params });
};
