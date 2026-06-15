import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import type { User, UserRole } from '@/types';

interface UserState {
  user: User | null;
  role: UserRole;
  setUser: (user: User | null) => void;
  setRole: (role: UserRole) => void;
  clearUser: () => void;
}

export const useUserStore = create<UserState>()(
  persist(
    (set) => ({
      user: null,
      role: 'member',
      setUser: (user) => set({ user }),
      setRole: (role) => set({ role }),
      clearUser: () => set({ user: null, role: 'member' }),
    }),
    {
      name: 'user-storage',
    }
  )
);
