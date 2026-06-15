'use client';

import { useState, useEffect } from 'react';

export function SplashScreen({ children }: { children: React.ReactNode }) {
  const [showSplash, setShowSplash] = useState(true);
  const [fading, setFading] = useState(false);

  useEffect(() => {
    const timer = setTimeout(() => {
      setFading(true);
      setTimeout(() => setShowSplash(false), 500);
    }, 2000);
    return () => clearTimeout(timer);
  }, []);

  return (
    <>
      {showSplash && (
        <div
          className={`fixed inset-0 z-[9999] bg-[#0a1628] transition-opacity duration-500 ${fading ? 'opacity-0' : 'opacity-100'}`}
        >
          <img
            src="/splash.webp"
            alt="LONGLINKS"
            className="w-full h-full object-cover"
          />
        </div>
      )}
      {children}
    </>
  );
}
