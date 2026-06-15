import axios, { AxiosError, InternalAxiosRequestConfig, AxiosResponse } from 'axios';
import type { ApiResponse } from '@/types';

const api = axios.create({
  baseURL: '/api',
  timeout: 15000,
  headers: {
    'Content-Type': 'application/json',
  },
});

// Token 管理
const TOKEN_KEY = 'auth-token';
const CRED_KEY = 'auth-cred';

export function getToken(): string | null {
  if (typeof window === 'undefined') return null;
  return localStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string): void {
  if (typeof window === 'undefined') return;
  localStorage.setItem(TOKEN_KEY, token);
}

export function removeToken(): void {
  if (typeof window === 'undefined') return;
  localStorage.removeItem(TOKEN_KEY);
}

export function saveCredentials(account: string, password: string): void {
  if (typeof window === 'undefined') return;
  localStorage.setItem(CRED_KEY, btoa(JSON.stringify({ account, password })));
}

export function getCredentials(): { account: string; password: string } | null {
  if (typeof window === 'undefined') return null;
  const raw = localStorage.getItem(CRED_KEY);
  if (!raw) return null;
  try {
    return JSON.parse(atob(raw));
  } catch {
    return null;
  }
}

export function clearCredentials(): void {
  if (typeof window === 'undefined') return;
  localStorage.removeItem(CRED_KEY);
}

let isRefreshing = false;
let pendingRequests: Array<{ resolve: (v: any) => void; reject: (e: any) => void; config: any }> = [];

async function tryAutoReLogin(): Promise<boolean> {
  const cred = getCredentials();
  if (!cred) return false;

  try {
    const type = /^1[3-9]\d{9}$/.test(cred.account) ? 1 : 2;
    const res = await axios.post(
      `${api.defaults.baseURL}/user/login`,
      { type, account: cred.account, password: cred.password },
      { headers: { 'Content-Type': 'application/json' }, timeout: 10000 }
    );
    const data = res.data;
    if (data?.data?.token) {
      setToken(data.data.token);
      // 同步到 zustand store
      const authStorage = localStorage.getItem('auth-storage');
      if (authStorage) {
        try {
          const parsed = JSON.parse(authStorage);
          parsed.state.token = data.data.token;
          parsed.state.isAuthenticated = true;
          localStorage.setItem('auth-storage', JSON.stringify(parsed));
        } catch {}
      }
      return true;
    }
  } catch {}
  return false;
}

function forceLogout(): void {
  removeToken();
  clearCredentials();
  if (typeof window !== 'undefined') {
    localStorage.removeItem('auth-storage');
    localStorage.removeItem('user-storage');
    window.location.href = '/login';
  }
}

// 请求拦截器
api.interceptors.request.use(
  (config: InternalAxiosRequestConfig) => {
    const token = getToken();
    if (token && config.headers) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => Promise.reject(error)
);

// 响应拦截器
api.interceptors.response.use(
  (response: AxiosResponse) => {
    const data = response.data as ApiResponse;
    const code = typeof data.code === 'string' ? parseInt(data.code) : data.code;

    // 被其他设备踢出：派发事件让 UI 层弹框处理（登录接口不触发）
    if (code === 1004) {
      const reqUrl = response.config?.url || '';
      const isLoginReq = reqUrl.includes('/user/login') || reqUrl.includes('/auth/');
      if (!isLoginReq) {
        if (typeof window !== 'undefined' && !(window as any).__kickedAlerted) {
          (window as any).__kickedAlerted = true;
          removeToken();
          clearCredentials();
          localStorage.removeItem('auth-storage');
          localStorage.removeItem('user-storage');
          window.dispatchEvent(new CustomEvent('account-kicked'));
        }
        return Promise.reject(new Error('账号在其他设备登录'));
      }
    }

    if (code === 1003) {
      const originalConfig = response.config;
      if (!(originalConfig as any)._retried) {
        if (!isRefreshing) {
          isRefreshing = true;
          return tryAutoReLogin().then((ok) => {
            isRefreshing = false;
            if (ok) {
              pendingRequests.forEach(({ resolve, config }) => {
                config.headers.Authorization = `Bearer ${getToken()}`;
                resolve(api.request(config));
              });
              pendingRequests = [];
              (originalConfig as any)._retried = true;
              originalConfig.headers.Authorization = `Bearer ${getToken()}`;
              return api.request(originalConfig);
            } else {
              pendingRequests.forEach(({ reject }) => reject(new Error('登录已过期')));
              pendingRequests = [];
              forceLogout();
              return Promise.reject(new Error('登录已过期，请重新登录'));
            }
          });
        } else {
          return new Promise((resolve, reject) => {
            pendingRequests.push({ resolve, reject, config: originalConfig });
          });
        }
      }
      forceLogout();
      return Promise.reject(new Error('登录已过期，请重新登录'));
    }

    if (code !== 0 && code !== 200) {
      return Promise.reject(new Error(data.message || '请求失败'));
    }
    return response.data;
  },
  (error: AxiosError<ApiResponse>) => {
    if (error.response?.status === 401) {
      const originalConfig = error.config;
      if (originalConfig && !(originalConfig as any)._retried) {
        if (!isRefreshing) {
          isRefreshing = true;
          return tryAutoReLogin().then((ok) => {
            isRefreshing = false;
            if (ok) {
              pendingRequests.forEach(({ resolve, config }) => {
                config.headers.Authorization = `Bearer ${getToken()}`;
                resolve(api.request(config));
              });
              pendingRequests = [];
              (originalConfig as any)._retried = true;
              originalConfig.headers!.Authorization = `Bearer ${getToken()}`;
              return api.request(originalConfig);
            } else {
              pendingRequests.forEach(({ reject }) => reject(new Error('登录已过期')));
              pendingRequests = [];
              forceLogout();
              return Promise.reject(new Error('登录已过期'));
            }
          });
        } else {
          return new Promise((resolve, reject) => {
            pendingRequests.push({ resolve, reject, config: originalConfig });
          });
        }
      }
      forceLogout();
    }
    const message = error.response?.data?.message || error.message || '网络错误';
    return Promise.reject(new Error(message));
  }
);

export default api;
