import api from '@/lib/api';
import type { ApiResponse } from '@/types';

export interface DepositRecord {
  id: number;
  user_id: number;
  chain: string;
  tx_hash?: string | null;
  from_address?: string | null;
  to_address?: string | null;
  amount: string;
  status: string;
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
  status: string;
  reject_reason?: string | null;
  created_at: string;
}

export async function applyDeposit(data: {
  amount: string;
  tx_hash?: string;
  from_address?: string;
  to_address?: string;
  chain?: string;
}): Promise<ApiResponse<DepositRecord>> {
  return api.post('/escrow/deposit/apply', data);
}

export async function applyWithdraw(data: {
  amount: string;
  to_address: string;
  chain?: string;
  gas_fee?: string;
  pay_password?: string;
}): Promise<ApiResponse<WithdrawalRecord>> {
  return api.post('/escrow/withdraw/apply', data);
}

export async function getMyDepositRecords(params?: { page?: number; page_size?: number }): Promise<ApiResponse<any>> {
  return api.get('/escrow/deposit/records', { params });
}

export async function getMyWithdrawRecords(params?: { page?: number; page_size?: number }): Promise<ApiResponse<any>> {
  return api.get('/escrow/withdraw/records', { params });
}

