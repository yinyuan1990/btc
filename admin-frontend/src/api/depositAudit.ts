import request from '@/lib/request';

export type DepositRecordStatus = 'pending' | 'confirmed' | 'failed';
export type WithdrawalRecordStatus = 'pending' | 'approved' | 'processing' | 'completed' | 'rejected';

export interface DepositRecord {
  id: number;
  user_id: number;
  chain: string;
  tx_hash?: string | null;
  from_address?: string | null;
  to_address?: string | null;
  amount: string;
  status: DepositRecordStatus;
  chain_verified?: number | null;
  chain_verify_result?: string | null;
  contract_tx_hash?: string | null;
  confirmed_at?: string | null;
  created_at: string;
}

export interface WithdrawalRecord {
  id: number;
  user_id: number;
  chain: string;
  to_address: string;
  amount: string;
  gas_fee: string;
  actual_amount: string;
  tx_hash?: string | null;
  status: WithdrawalRecordStatus;
  admin_id?: number | null;
  reject_reason?: string | null;
  approved_at?: string | null;
  completed_at?: string | null;
  created_at: string;
}

export const getDepositRecords = (params?: { page?: number; page_size?: number; status?: string }) => {
  return request.get('/admin/deposit-records', { params });
};

export const getWithdrawalRecords = (params?: { page?: number; page_size?: number; status?: string }) => {
  return request.get('/admin/withdrawal-records', { params });
};

export const verifyDepositRecord = (id: number) => {
  return request.post(`/admin/deposit-records/${id}/verify`);
};

export const reviewDepositRecord = (id: number, data: { approve: boolean }) => {
  return request.post(`/admin/deposit-records/${id}/review`, data);
};

export const reviewWithdrawalRecord = (id: number, data: { approve: boolean; reject_reason?: string }) => {
  return request.post(`/admin/withdrawal-records/${id}/review`, data);
};

export const retryWithdrawalTransfer = (id: number) => {
  return request.post(`/admin/withdrawal-records/${id}/retry-transfer`);
};

