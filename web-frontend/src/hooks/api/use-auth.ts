import { useMutation, useQuery } from '@tanstack/react-query';
import { login, loginByEmail, sendSmsCode, sendLoginSmsCode, sendLoginEmailCode, sendEmailCode, getCurrentUser, logout, passwordLogin, register } from '@/lib/api/auth';
import { useAuthStore } from '@/stores/auth';
import { useUserStore } from '@/stores/user';
import { saveCredentials, clearCredentials } from '@/lib/api';

// 发送注册验证码
export function useSendSmsCode() {
  return useMutation({
    mutationFn: sendSmsCode,
  });
}

// 发送登录验证码
export function useSendLoginSmsCode() {
  return useMutation({
    mutationFn: sendLoginSmsCode,
  });
}

export function useSendEmailCode() {
  return useMutation({
    mutationFn: sendEmailCode,
  });
}

export function useSendLoginEmailCode() {
  return useMutation({
    mutationFn: sendLoginEmailCode,
  });
}

export function useEmailLogin() {
  const authLogin = useAuthStore((s) => s.login);
  const setUser = useUserStore((s) => s.setUser);
  const setRole = useUserStore((s) => s.setRole);

  return useMutation({
    mutationFn: ({ email, code }: { email: string; code: string }) => loginByEmail(email, code),
    onSuccess: (res) => {
      authLogin(res.data.token);
      setUser(res.data.user);
      if (res.data.user?.isMerchant) {
        setRole('merchant');
      } else {
        setRole('member');
      }
    },
  });
}

export function useLogin() {
  const authLogin = useAuthStore((s) => s.login);
  const setUser = useUserStore((s) => s.setUser);
  const setRole = useUserStore((s) => s.setRole);

  return useMutation({
    mutationFn: ({ phone, code }: { phone: string; code: string }) => login(phone, code),
    onSuccess: (res) => {
      authLogin(res.data.token);
      setUser(res.data.user);
      // 根据 isMerchant 自动设置角色
      if (res.data.user?.isMerchant) {
        setRole('merchant');
      } else {
        setRole('member');
      }
    },
  });
}

export function usePasswordLogin() {
  const authLogin = useAuthStore((s) => s.login);
  const setUser = useUserStore((s) => s.setUser);
  const setRole = useUserStore((s) => s.setRole);

  return useMutation({
    mutationFn: ({ account, password }: { account: string; password: string }) =>
      passwordLogin(account, password),
    onSuccess: (res: any, variables) => {
      const data = res?.data || res;
      const token = data?.token;
      const user = data?.user;
      if (!token) {
        throw new Error(res?.message || '登录响应异常');
      }
      authLogin(token);
      setUser(user);
      saveCredentials(variables.account, variables.password);
      if (user?.isMerchant) {
        setRole('merchant');
      } else {
        setRole('member');
      }
    },
  });
}

export function useRegister() {
  const authLogin = useAuthStore((s) => s.login);
  const setUser = useUserStore((s) => s.setUser);
  const setRole = useUserStore((s) => s.setRole);

  return useMutation({
    mutationFn: register,
    onSuccess: (res) => {
      authLogin(res.data.token);
      setUser(res.data.user);
      // 根据 isMerchant 自动设置角色
      if (res.data.user?.isMerchant) {
        setRole('merchant');
      } else {
        setRole('member');
      }
    },
  });
}

export function useCurrentUser() {
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const setUser = useUserStore((s) => s.setUser);
  const setRole = useUserStore((s) => s.setRole);

  return useQuery({
    queryKey: ['currentUser'],
    queryFn: async () => {
      const res = await getCurrentUser();
      setUser(res.data);
      if (res.data?.isMerchant) {
        setRole('merchant');
      }
      return res.data;
    },
    enabled: isAuthenticated,
  });
}

export function useLogout() {
  const authLogout = useAuthStore((s) => s.logout);
  const clearUser = useUserStore((s) => s.clearUser);

  return useMutation({
    mutationFn: logout,
    onSettled: () => {
      authLogout();
      clearUser();
      clearCredentials();
    },
  });
}
