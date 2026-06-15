'use client';

import Link from 'next/link';
import { usePathname, useRouter } from 'next/navigation';
import { cn } from '@/lib/utils';
import { Home, FileText, Wallet, User, Store } from 'lucide-react';
import { useUserStore } from '@/stores/user';

interface BottomNavProps {
  role?: 'member' | 'merchant';
}

export function BottomNav({ role = 'member' }: BottomNavProps) {
  const pathname = usePathname();
  const router = useRouter();
  const user = useUserStore((s) => s.user);
  const setRole = useUserStore((s) => s.setRole);
  const isMerchant = user?.isMerchant;

  const memberMenus = [
    { icon: Home, label: 'C2C', href: '/c2c' },
    { icon: FileText, label: '订单', href: '/order' },
    ...(isMerchant ? [{ icon: Store, label: '承兑商', href: '/merchant/listing', switchRole: true }] : [
      { icon: Wallet, label: '资产', href: '/asset' },
    ]),
    { icon: User, label: '我的', href: '/profile' },
  ];

  const merchantMenus = [
    { icon: Store, label: '挂单', href: '/merchant/listing' },
    { icon: FileText, label: '订单', href: '/merchant/orders' },
    { icon: Wallet, label: '保证金', href: '/merchant/deposit' },
    { icon: User, label: '我的', href: '/profile' },
  ];

  const menus = role === 'merchant' ? merchantMenus : memberMenus;

  const handleClick = (menu: typeof menus[number], e: React.MouseEvent) => {
    if ('switchRole' in menu && menu.switchRole && role !== 'merchant') {
      e.preventDefault();
      setRole('merchant');
      router.push(menu.href);
    }
  };

  return (
    <nav className="fixed bottom-0 left-0 right-0 z-50 bg-white border-t border-gray-200 lg:hidden">
      <div className={cn('grid h-16', menus.length === 5 ? 'grid-cols-5' : 'grid-cols-4')}>
        {menus.map((menu) => {
          const Icon = menu.icon;
          const isActive = pathname === menu.href || 
            (menu.href !== '/' && pathname.startsWith(menu.href));

          return (
            <Link
              key={menu.href + menu.label}
              href={menu.href}
              onClick={(e) => handleClick(menu, e)}
              className={cn(
                'flex flex-col items-center justify-center gap-1 transition-colors',
                isActive
                  ? 'text-primary'
                  : 'text-gray-500 hover:text-gray-700'
              )}
            >
              <Icon className="h-5 w-5" />
              <span className="text-xs">{menu.label}</span>
            </Link>
          );
        })}
      </div>
    </nav>
  );
}
