'use client';

import { useEffect, useRef } from 'react';
import api from '@/lib/api';
import { useAuthStore } from '@/stores/auth';

const HEARTBEAT_INTERVAL = 5 * 1000;

export function useHeartbeat() {
  const isAuthenticated = useAuthStore((s) => s.isAuthenticated);
  const workerRef = useRef<Worker | null>(null);

  useEffect(() => {
    if (!isAuthenticated) return;

    const ping = () => {
      api.get('/escrow/heartbeat').catch(() => {});
    };

    ping();

    // Web Worker keeps ticking even when tab is in background
    try {
      const blob = new Blob(
        [`setInterval(()=>postMessage('ping'),${HEARTBEAT_INTERVAL})`],
        { type: 'application/javascript' }
      );
      const worker = new Worker(URL.createObjectURL(blob));
      worker.onmessage = () => ping();
      workerRef.current = worker;

      return () => {
        worker.terminate();
        workerRef.current = null;
      };
    } catch {
      // Fallback for environments without Worker support
      const timer = setInterval(ping, HEARTBEAT_INTERVAL);
      return () => clearInterval(timer);
    }
  }, [isAuthenticated]);
}
