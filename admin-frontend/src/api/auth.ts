import request from '@/lib/request';

export interface LoginParams {
  username: string;
  password: string;
}

export interface RegisterParams {
  username: string;
  password: string;
  password_confirmation: string;
}

export interface AdminUser {
  id: number;
  username: string;
  role: number;
}

// 注册
export const register = (data: RegisterParams) => {
  return request.post('/register', data);
};

// 登录
export const login = (data: LoginParams) => {
  return request.post('/login', data, {
    skipAuth: true,
    skipGlobalErrorHandler: true,
  });
};

// 获取当前用户信息
export const getCurrentUser = () => {
  return request.get('/user/info');
};

// 登出
export const logout = () => {
  return request.post('/logout');
};
