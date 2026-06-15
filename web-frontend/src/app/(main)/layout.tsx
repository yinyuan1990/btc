'use client';

import { useEffect, useRef } from 'react';
import { usePathname } from 'next/navigation';
import { AuthGuard } from '@/components/auth-guard';
import { MainLayout } from '@/components/layout';
import { useHeartbeat } from '@/hooks/use-heartbeat';

function HeartbeatWrapper({ children }: { children: React.ReactNode }) {
  useHeartbeat();
  return <>{children}</>;
}

function RouteTracker() {
  const pathname = usePathname();
  const prevPathRef = useRef<string | null>(null);
  const navStartRef = useRef<number>(0);

  useEffect(() => {
    const prev = prevPathRef.current;
    if (prev !== null && prev !== pathname) {
      const elapsed = performance.now() - navStartRef.current;
      console.log(`[PERF] nav DONE ${prev} -> ${pathname} took ${Math.round(elapsed)}ms`);
    }
    prevPathRef.current = pathname;
  }, [pathname]);

  useEffect(() => {
    const onClick = (e: MouseEvent) => {
      const a = (e.target as HTMLElement | null)?.closest('a[href]') as HTMLAnchorElement | null;
      if (!a) return;
      const href = a.getAttribute('href') || '';
      if (href.startsWith('/')) {
        navStartRef.current = performance.now();
        console.log(`[PERF] nav START -> ${href}`);
      }
    };
    document.addEventListener('click', onClick, true);
    return () => document.removeEventListener('click', onClick, true);
  }, []);

  return null;
}

export default function MainGroupLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <AuthGuard>
      <HeartbeatWrapper>
        <RouteTracker />
        <MainLayout>{children}</MainLayout>
      </HeartbeatWrapper>
    </AuthGuard>
  );
}
