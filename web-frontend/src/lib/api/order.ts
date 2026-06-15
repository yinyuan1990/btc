import api from '@/lib/api';
import type { ApiResponse, EscrowOrder, PaginatedData, ChatMessage } from '@/types';

// 创建订单（系统自动撮合）
export async function createOrder(data: {
  order_type: number;
  pay_type: string;
  usdt_amount: string;
  cny_amount: string;
  listing_id?: number;
}): Promise<ApiResponse<EscrowOrder>> {
  return api.post('/escrow/order/create', data);
}

// 创建买单（别名）
export async function createBuyOrder(data: {
  order_type: number;
  pay_type: string;
  usdt_amount: string;
  cny_amount: string;
}): Promise<ApiResponse<EscrowOrder>> {
  return createOrder(data);
}

// 获取订单列表
export async function getOrders(params?: {
  status?: number;
  page?: number;
  pageSize?: number;
}): Promise<ApiResponse<PaginatedData<EscrowOrder>>> {
  return api.get('/escrow/order/list', { params });
}

// 获取订单详情
export async function getOrderDetail(id: number): Promise<ApiResponse<EscrowOrder>> {
  return api.get(`/escrow/order/${id}`);
}

// 确认已付款
export async function confirmPaid(orderId: number): Promise<ApiResponse> {
  return api.post(`/escrow/order/${orderId}/confirm-paid`);
}

// 取消订单
export async function cancelOrder(orderId: number): Promise<ApiResponse> {
  return api.post(`/escrow/order/${orderId}/cancel`);
}

// 获取聊天消息
export async function getChatMessages(orderId: number): Promise<ApiResponse<ChatMessage[]>> {
  return api.get(`/escrow/chat/${orderId}`);
}

// 发送聊天消息
export async function sendMessage(data: {
  order_id: number;
  content: string;
  msg_type: number;
  file_url?: string;
}): Promise<ApiResponse<ChatMessage>> {
  return api.post('/escrow/chat/send', data);
}

// 上传凭证
export async function uploadProof(data: FormData): Promise<ApiResponse<{ url: string }>> {
  return api.post('/escrow/proof/upload', data, {
    headers: { 'Content-Type': 'multipart/form-data' },
  });
}

// 获取凭证列表
export async function getProofs(orderId: number): Promise<ApiResponse> {
  return api.get(`/escrow/proof/${orderId}`);
}

// 创建卖单
export async function createSellOrder(data: {
  usdt_amount: string;
  price: string;
  payment_methods: string[];
}): Promise<ApiResponse<EscrowOrder>> {
  return api.post('/escrow/order/sell', data);
}

// 释放订单（承兑商确认收款）
export async function releaseOrder(orderId: number): Promise<ApiResponse> {
  return api.post(`/escrow/order/${orderId}/release`);
}

// 申请仲裁
export async function applyArbitration(data: {
  order_id: number;
  reason: string;
  evidence?: string[];
}): Promise<ApiResponse> {
  return api.post('/escrow/arbitration/apply', data);
}

// 申诉未收到付款（承兑商/卖家使用）
export async function disputeNotPaid(orderId: number, reason?: string): Promise<ApiResponse> {
  return api.post(`/escrow/order/${orderId}/dispute-not-paid`, {
    reason: reason || '承兑商申诉：未收到付款，未收到资金',
  });
}