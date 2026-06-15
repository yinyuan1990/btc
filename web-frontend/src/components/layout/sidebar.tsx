'use client';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import {
  Home,
  ShoppingCart,
  FileText,
  Wallet,
  ListOrdered,
  Shield,
  RefreshCw,
  User,
  Store,
  Users,
  CircleDollarSign,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { useUserStore } from '@/stores/user';
import type { UserRole } from '@/types';

interface SidebarProps {
  role: UserRole;
}

const baseMemberMenus = [
  { href: '/c2c', label: 'C2C', icon: Home },
  { href: '/order', label: '订单', icon: FileText },
  { href: '/asset', label: '资产', icon: Wallet },
];

const merchantCenterMenu = { href: '/merchant/listing', label: '承兑商中心', icon: Store, switchRole: true as const };

const merchantMenus = [
  { href: '/merchant/listing', label: '挂单管理', icon: ListOrdered },
  { href: '/merchant/orders', label: '订单', icon: FileText },
  { href: '/merchant/deposit', label: '保证金', icon: CircleDollarSign },
  { href: '/profile', label: '我的', icon: User },
];

export function Sidebar({ role }: SidebarProps) {
  const pathname = usePathname();
  const router = useRouter();
  const user = useUserStore((s) => s.user);
  const setRole = useUserStore((s) => s.setRole);
  const isMerchant = user?.isMerchant;

  const memberMenus = [
    ...baseMemberMenus,
    ...(isMerchant ? [merchantCenterMenu] : []),
    { href: '/profile', label: '我的', icon: User },
  ];

  const menus = role === 'merchant' ? merchantMenus : memberMenus;

  const handleRoleSwitch = () => {
    const newRole = role === 'member' ? 'merchant' : 'member';
    setRole(newRole);
    router.push(newRole === 'merchant' ? '/merchant/listing' : '/c2c');
  };

  const handleMenuClick = (item: typeof menus[number], e: React.MouseEvent) => {
    if ('switchRole' in item && item.switchRole && role !== 'merchant') {
      e.preventDefault();
      setRole('merchant');
      router.push(item.href);
    }
  };

  return (
    <aside className="fixed left-0 top-0 h-screen w-60 bg-popover border-r border-border flex flex-col">
      <div className="h-16 flex items-center px-6 border-b border-border">
        <span className="text-xl font-bold text-primary">LongLinks</span>
      </div>

      <nav className="flex-1 p-4 space-y-1 overflow-y-auto">
        {menus.map((item) => {
          const isActive = pathname === item.href || 
            (item.href !== '/c2c' && item.href !== '/profile' && pathname.startsWith(item.href));
          return (
            <Link
              key={item.href + item.label}
              href={item.href}
              onClick={(e) => handleMenuClick(item, e)}
              className={cn(
                'flex items-center gap-3 px-4 py-3 rounded-lg text-sm transition-colors',
                isActive
                  ? 'bg-primary/10 text-primary'
                  : 'text-muted-foreground hover:bg-secondary hover:text-foreground'
              )}
            >
              <item.icon className="w-5 h-5" />
              {item.label}
            </Link>
          );
        })}
      </nav>

      {isMerchant && (
        <div className="p-4 border-t border-border">
          <button
            onClick={handleRoleSwitch}
            className="w-full flex items-center justify-center gap-2 px-4 py-2 rounded-lg bg-secondary text-sm text-muted-foreground hover:text-foreground transition-colors"
          >
            <RefreshCw className="w-4 h-4" />
            切换到{role === 'member' ? '承兑商' : '会员'}
          </button>
        </div>
      )}
    </aside>
  );
}
