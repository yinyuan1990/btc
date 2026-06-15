'use client';

import { useState, useEffect, useCallback } from 'react';

interface UseCountdownOptions {
  targetTime: string | Date;
  onTimeout?: () => void;
}

export function useCountdown({ targetTime, onTimeout }: UseCountdownOptions) {
  const [seconds, setSeconds] = useState(0);
  const [isExpired, setIsExpired] = useState(false);

  const calculateRemaining = useCallback(() => {
    const target = new Date(targetTime).getTime();
    const now = Date.now();
    const diff = Math.max(0, Math.floor((target - now) / 1000));
    return diff;
  }, [targetTime]);

  useEffect(() => {
    setSeconds(calculateRemaining());

    const timer = setInterval(() => {
      const remaining = calculateRemaining();
      setSeconds(remaining);

      if (remaining <= 0) {
        setIsExpired(true);
        clearInterval(timer);
        onTimeout?.();
      }
    }, 1000);

    return () => clearInterval(timer);
  }, [calculateRemaining, onTimeout]);

  const minutes = Math.floor(seconds / 60);
  const secs = seconds % 60;
  const formatted = `${minutes.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;

  return { seconds, minutes, secs, formatted, isExpired };
}
