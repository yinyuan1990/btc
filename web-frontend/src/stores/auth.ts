import { create } from 'zustand';
import { persist, createJSONStorage } from 'zustand/middleware';
import api, { setToken, removeToken } from '@/lib/api';

interface AuthState {
  token: string | null;
  isAuthenticated: boolean;
  login: (token: string) => void;
  logout: () => void;
}

const customStorage = {
  getItem: (name: string) => {
    const value = localStorage.getItem(name);
    return value;
  },
  setItem: (name: string, value: string) => {
    localStorage.setItem(name, value);
    document.cookie = `${name}=${encodeURIComponent(value)}; path=/; max-age=2592000`;
  },
  removeItem: (name: string) => {
    localStorage.removeItem(name);
    document.cookie = `${name}=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT`;
  },
};

export const useAuthStore = create<AuthState>()(
  persist(
    (set) => ({
      token: null,
      isAuthenticated: false,
      login: (token: string) => {
        setToken(token);
        set({ token, isAuthenticated: true });
      },
      logout: () => {
        api.post('/user/logout').catch(() => {});
        removeToken();
        set({ token: null, isAuthenticated: false });
      },
    }),
    {
      name: 'auth-storage',
      storage: createJSONStorage(() => customStorage),
      onRehydrateStorage: () => (state) => {
        if (state?.token) {
          setToken(state.token);
        }
      },
    }
  )
);
