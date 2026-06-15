import axios, { AxiosError, InternalAxiosRequestConfig } from 'axios';
import { message } from 'antd';

const request = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/admin-api',
  timeout: 30000,
  withCredentials: true,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
});

// 请求拦截器
request.interceptors.request.use(
  (config: InternalAxiosRequestConfig) => {
    const token = localStorage.getItem('admin_token');
    if (token && !config.skipAuth) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => {
    return Promise.reject(error);
  }
);

// 响应拦截器
request.interceptors.response.use(
  (response) => {
    // 如果是blob响应（文件下载），直接返回
    if (response.config.responseType === 'blob') {
      return response.data;
    }
    
    const { code, result_code, message: msg } = response.data;
    
    // 检查 result_code 是否为 FAIL，或者 code 不为 0 和 200
    if (result_code === 'FAIL' || (code !== 0 && code !== 200)) {
      message.error(msg || '请求失败');
      return Promise.reject(new Error(msg || '请求失败'));
    }
    
    return response.data;
  },
  (error: AxiosError<any>) => {
    const config = error.config as InternalAxiosRequestConfig | undefined;
    if (config?.skipGlobalErrorHandler) {
      return Promise.reject(error);
    }

    // 只在401时跳转到登录页
    if (error.response?.status === 401) {
      localStorage.removeItem('admin_token');
      localStorage.removeItem('admin_user');
      if (!window.location.pathname.endsWith('/login')) {
        window.location.href = '/admin/login';
        message.error('登录已过期，请重新登录');
      }
    } else if (error.code === 'ECONNABORTED') {
      message.error('请求超时，请检查网络连接');
    } else {
      // 其他错误只显示消息，不跳转
      const errorMsg = error.response?.data?.message || error.message || '网络错误';
      message.error(errorMsg);
    }
    return Promise.reject(error);
  }
);

export default request;
