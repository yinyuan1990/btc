import request from '@/lib/request';

export interface Order {
  id: number;
  order_no: string;
  member_id: number;
  merchant_id: number;
  order_type: number;
  usdt_amount: string;
  cny_amount: string;
  price: string;
  status: number;
  created_at: string;
  updated_at: string;
}

export interface OrderListParams {
  page?: number;
  per_page?: number;
  status?: number;
  order_type?: number;
  order_no?: string;
  source?: string;
}

// 订单列表
export const getOrderList = (params: OrderListParams) => {
  return request.get('/admin/order/list', { params });
};

// 订单详情
export const getOrderDetail = (id: number) => {
  return request.get(`/admin/order/${id}`);
};

// 强制释放
export const forceRelease = (id: number, reason: string) => {
  return request.post(`/admin/order/${id}/force-release`, { reason });
};

// 强制取消
export const forceCancel = (id: number, reason: string) => {
  return request.post(`/admin/order/${id}/force-cancel`, { reason });
};

// 订单统计
export const getOrderStats = () => {
  return request.get('/admin/order/stats');
};

// 订单趋势
export const getOrderTrend = (days: number = 7) => {
  return request.get('/admin/order/trend', { params: { days } });
};
