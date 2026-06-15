import api from '@/lib/api';
import type { ApiResponse, User } from '@/types';

// 发送短信验证码（注册用）
export async function sendSmsCode(phone: string): Promise<ApiResponse> {
  return api.post('/register/sendSmsCode', { 
    phone,
    country_code: '86',
    type: 1  // 1=注册验证码
  });
}

// 发送短信验证码（登录用）
export async function sendLoginSmsCode(phone: string): Promise<ApiResponse> {
  return api.post('/register/sendSmsCode', { 
    phone,
    country_code: '86',
    type: 2  // 2=登录验证码
  });
}

// 发送邮箱验证码
export async function sendEmailCode(email: string): Promise<ApiResponse> {
  return api.post('/register/sendEmailCode', { 
    email
  });
}

// 短信登录
export async function login(phone: string, code: string): Promise<ApiResponse<{ token: string; user: User }>> {
  return api.post('/auth/login', { phone, code, login_type: 'sms' });
}

// 邮箱验证码登录
export async function loginByEmail(email: string, code: string): Promise<ApiResponse<{ token: string; user: User }>> {
  return api.post('/auth/login', { email, code, login_type: 'email' });
}

// 发送登录邮箱验证码
export async function sendLoginEmailCode(email: string): Promise<ApiResponse> {
  return api.post('/register/sendEmailCode', { email });
}

// 密码登录
export async function passwordLogin(account: string, password: string): Promise<ApiResponse<{ token: string; user: User }>> {
  const type = /^1[3-9]\d{9}$/.test(account) ? 1 : 2;
  console.log('[OTC-Login] baseURL:', api.defaults.baseURL);
  console.log('[OTC-Login] request -> POST /user/login type=' + type);
  const res = await api.post('/user/login', { 
    type,
    account, 
    password 
  });
  console.log('[OTC-Login] response:', JSON.stringify(res));
  return res;
}

// 注册
export async function register(data: {
  type: number;
  account: string;
  code: string;
  password: string;
  password_confirmation: string;
  payword?: string;
  country_code?: string;
  invite_code?: string;
}): Promise<ApiResponse<{ token: string; user: User }>> {
  return api.post('/user/register', data);
}

// 获取当前用户信息
export async function getCurrentUser(): Promise<ApiResponse<User>> {
  return api.get('/user/getUserInfo');
}

// 退出登录
export async function logout(): Promise<ApiResponse> {
  return api.post('/user/logout');
}
