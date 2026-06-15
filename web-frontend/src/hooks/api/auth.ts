import { useMutation } from '@tanstack/react-query';
import api, { setToken, saveCredentials, clearCredentials } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import { useUserStore } from '@/stores/user';

interface LoginParams {
  phone: string;
  code: string;
}

interface PasswordLoginParams {
  account: string;
  password: string;
}

interface LoginResponse {
  token: string;
  user: {
    id: number;
    phone: string;
    nickname: string;
    isMerchant: boolean;
    merchantId?: number;
  };
}

// 发送验证码
export function useSendSmsCode() {
  return useMutation({
    mutationFn: async (phone: string) => {
      return api.post('/auth/send-code', { phone });
    },
  });
}

// 验证码登录
export function useLogin() {
  const { login } = useAuthStore();
  const { setUser } = useUserStore();

  return useMutation({
    mutationFn: async (params: LoginParams) => {
      const response = await api.post<LoginResponse>('/auth/login', params);
      return response;
    },
    onSuccess: (data: any) => {
      // 检查返回数据是否有效
      if (data?.data?.token) {
        setToken(data.data.token);
        login(data.data.token);
        if (data.data.user) {
          setUser(data.data.user);
        }
      } else {
        // 如果没有 token，抛出错误
        throw new Error(data?.message || '登录失败，未获取到token');
      }
    },
  });
}

// 密码登录
export function usePasswordLogin() {
  const { login } = useAuthStore();
  const { setUser } = useUserStore();

  return useMutation({
    mutationFn: async (params: PasswordLoginParams) => {
      // 后端路由是 /api/user/login，参数格式需要调整
      const response = await api.post<LoginResponse>('/user/login', {
        account: params.account,
        password: params.password,
        type: 'password' // 标识为密码登录
      });
      return response;
    },
    onSuccess: (data: any, variables: PasswordLoginParams) => {
      if (data?.data?.token) {
        setToken(data.data.token);
        login(data.data.token);
        saveCredentials(variables.account, variables.password);
        if (data.data.user) {
          setUser(data.data.user);
        }
      } else {
        throw new Error(data?.message || '登录失败，未获取到token');
      }
    },
  });
}

// 登出
export function useLogout() {
  const { logout } = useAuthStore();
  const { clearUser } = useUserStore();

  return useMutation({
    mutationFn: async () => {
      return api.post('/auth/logout');
    },
    onSuccess: () => {
      logout();
      clearUser();
      clearCredentials();
    },
  });
}
