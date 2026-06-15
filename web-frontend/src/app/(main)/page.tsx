'use client';

import { useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { useUserStore } from '@/stores/user';

export default function HomePage() {
  const router = useRouter();
  const user = useUserStore((s) => s.user);
  const role = useUserStore((s) => s.role);

  useEffect(() => {
    if (user?.isMerchant || role === 'merchant') {
      router.replace('/merchant/listing');
    } else {
      router.replace('/c2c');
    }
  }, [router, user, role]);
  return null;
}
