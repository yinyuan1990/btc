import request from '../lib/request';

export interface Agent {
  id: number;
  user_id: number;
  agent_code: string;
  level: number;
  commission_rate: number;
  status: number;
  total_commission: number;
  available_balance: number;
  frozen_balance: number;
  subordinate_count: number;
  username?: string;
  phone?: string;
  created_at: string;
}

export interface AgentListParams {
  keyword?: string;
  status?: string;
  page?: number;
  page_size?: number;
  sort_by?: string;
  sort_order?: string;
}

export interface CommissionConfig {
  commission_rate: number;
  settlement_cycle: string;
  min_withdrawal_amount: number;
}

// 获取代理列表
export const getAgentList = (params: AgentListParams) => {
  return request.get('/admin/agent/list', { params });
};

// 获取代理详情
export const getAgentDetail = (id: number) => {
  return request.get(`/admin/agent/${id}`);
};

// 获取推广数据
export const getPromotionData = (id: number) => {
  return request.get(`/admin/agent/${id}/promotion-data`);
};

// 获取佣金配置
export const getCommissionConfig = () => {
  return request.get('/admin/agent/commission-config');
};

// 更新佣金配置
export const updateCommissionConfig = (data: CommissionConfig) => {
  return request.post('/admin/agent/commission-config', data);
};

// 获取提现审核列表
export const getWithdrawalList = (params: any) => {
  return request.get('/admin/agent/withdrawal/list', { params });
};

// 审核提现
export const reviewWithdrawal = (id: number, data: { action: string; reason?: string }) => {
  return request.post(`/admin/agent/withdrawal/${id}/review`, data);
};
