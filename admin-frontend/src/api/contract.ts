import request from '@/lib/request';

// 获取合约概览
export const getContractOverview = () => {
  return request.get('/admin/contract/overview');
};

// 获取合约交易记录
export const getContractTransactions = (params: {
  page: number;
  page_size: number;
  type?: 'lock' | 'release';
  status?: 'success' | 'failed' | 'pending';
  start_date?: string;
  end_date?: string;
  order_no?: string;
}) => {
  return request.get('/admin/contract/transactions', { params });
};

// 获取交易详情（通过订单ID）
export const getTransactionDetail = (id: number) => {
  return request.get(`/admin/order/${id}`);
};

// 手动锁定USDT
export const lockUSDT = (data: {
  order_no: string;
  amount: string;
  to_address: string;
  verify_code: string;
}) => {
  return request.post('/admin/contract/lock', data);
};

// 手动放币
export const releaseUSDT = (data: {
  order_no: string;
  amount: string;
  to_address: string;
  verify_code: string;
}) => {
  return request.post('/admin/contract/release', data);
};

// 获取Gas费统计
export const getGasStats = (params: { period: 'day' | 'week' | 'month' }) => {
  return request.get('/admin/contract/gas', { params });
};

// 获取WeBASE配置
export const getWeBASEConfig = () => {
  return request.get('/admin/contract/webase');
};

// 更新WeBASE配置
export const updateWeBASEConfig = (data: {
  node_url: string;
  contract_address: string;
  private_key: string;
  gas_price: string;
  gas_limit: number;
}) => {
  return request.post('/admin/contract/webase', data);
};

// 测试WeBASE连接
export const testWeBASEConnection = () => {
  return request.post('/admin/contract/webase/test');
};

// ==================== 新合约配置 API ====================

export const getContractConfigOverview = () => {
  return request.get('/admin/contract-config/overview');
};

export const setDefaultFeeRate = (rate_bps: number) => {
  return request.post('/admin/contract-config/fee-rate', { rate_bps });
};

export const setMerchantFeeRate = (merchant_address: string, rate_bps: number) => {
  return request.post('/admin/contract-config/merchant-fee-rate', { merchant_address, rate_bps });
};

export const setFeeAddresses = (data: { platform: string; channel: string; business: string; forex: string }) => {
  return request.post('/admin/contract-config/fee-addresses', data);
};

export const setFeeRatios = (data: { platform: number; channel: number; business: number; forex: number }) => {
  return request.post('/admin/contract-config/fee-ratios', data);
};

export const batchSettleFees = () => {
  return request.post('/admin/contract-config/batch-settle');
};

export const getMerchantOnChain = (address: string) => {
  return request.get('/admin/contract-config/merchant', { params: { address } });
};

export const getOrderOnChain = (orderId: number) => {
  return request.get(`/admin/contract-config/order/${orderId}`);
};

export const getForexBalance = (address: string) => {
  return request.get('/admin/contract-config/forex-balance', { params: { address } });
};
