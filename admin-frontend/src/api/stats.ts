import request from '@/lib/request';

// 获取交易统计
export const getTradeStats = (params: { start_date: string; end_date: string }) => {
  return request.get('/admin/stats/trade', { params });
};

// 获取分润统计
export const getProfitStats = (params: { start_date: string; end_date: string }) => {
  return request.get('/admin/stats/profit', { params });
};

// 获取承兑商业绩
export const getMerchantStats = (params: {
  start_date: string;
  end_date: string;
  sort_by: 'volume' | 'rate' | 'score';
}) => {
  return request.get('/admin/stats/merchant', { params });
};

// 获取会员资产汇总
export const getAssetStats = () => {
  return request.get('/admin/stats/asset');
};

// 获取Gas费报表
export const getGasStats = (params: { start_date: string; end_date: string }) => {
  return request.get('/admin/stats/gas', { params });
};

// 获取控制台概览数据
export const getOverviewStats = (params?: { time_range?: '7d' | '30d' | 'all' }) => {
  return request.get('/admin/stats/overview', { params });
};

// 导出报表
export const exportStats = (params: {
  type: 'trade' | 'profit' | 'merchant' | 'asset' | 'gas';
  start_date: string;
  end_date: string;
}) => {
  return request.get('/admin/stats/export', { params, responseType: 'blob' });
};
