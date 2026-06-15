'use client';

import { useRouter } from 'next/navigation';
import { ChevronLeft } from 'lucide-react';
import { cn } from '@/lib/utils';

interface HeaderProps {
  title: string;
  showBack?: boolean;
  rightAction?: React.ReactNode;
  className?: string;
}

export function Header({ title, showBack = false, rightAction, className }: HeaderProps) {
  const router = useRouter();

  return (
    <header
      className={cn(
        'sticky top-0 z-40 h-14 bg-popover border-b border-border flex items-center px-4',
        className
      )}
    >
      {showBack && (
        <button
          onClick={() => router.back()}
          className="mr-3 p-1 -ml-1 text-muted-foreground hover:text-foreground"
        >
          <ChevronLeft className="w-6 h-6" />
        </button>
      )}
      <h1 className="flex-1 text-lg font-medium truncate">{title}</h1>
      {rightAction && <div className="ml-3">{rightAction}</div>}
    </header>
  );
}
