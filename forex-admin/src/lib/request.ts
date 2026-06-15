import axios, { InternalAxiosRequestConfig } from 'axios';
import { message } from 'antd';

const request = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/admin-api/forex-admin',
  timeout: 30000,
  headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
});

request.interceptors.request.use((config: InternalAxiosRequestConfig) => {
  const token = localStorage.getItem('forex_token');
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

request.interceptors.response.use(
  (response) => {
    const { code, message: msg } = response.data;
    if (code !== 0 && code !== 200) {
      message.error(msg || '请求失败');
      return Promise.reject(new Error(msg));
    }
    return response.data;
  },
  (error) => {
    if (error.response?.status === 401) {
      localStorage.removeItem('forex_token');
      localStorage.removeItem('forex_platform');
      if (!window.location.pathname.endsWith('/login')) {
        window.location.href = '/forex-admin/login';
        message.error('登录已过期');
      }
    } else {
      message.error(error.response?.data?.message || '网络错误');
    }
    return Promise.reject(error);
  }
);

export default request;
