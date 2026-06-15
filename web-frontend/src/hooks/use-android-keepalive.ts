'use client';

import { useEffect, useRef, useCallback, useState } from 'react';

function isAndroid(): boolean {
  if (typeof navigator === 'undefined') return false;
  return /android/i.test(navigator.userAgent);
}

function isNativeApp(): boolean {
  if (typeof window === 'undefined') return false;
  return !!(window as any).NativeApp;
}

function getAndroidBrand(): string | null {
  if (typeof navigator === 'undefined') return null;
  const ua = navigator.userAgent.toLowerCase();
  if (ua.includes('oneplus') || ua.includes('oppo') || ua.includes('realme') || ua.includes('coloros'))
    return 'oneplus';
  if (ua.includes('huawei') || ua.includes('honor') || ua.includes('harmonyos'))
    return 'huawei';
  if (ua.includes('xiaomi') || ua.includes('redmi') || ua.includes('miui') || ua.includes('poco'))
    return 'xiaomi';
  if (ua.includes('vivo'))
    return 'vivo';
  if (ua.includes('samsung'))
    return 'samsung';
  if (ua.includes('meizu'))
    return 'meizu';
  return 'generic';
}

const BATTERY_GUIDE: Record<string, { brand: string; steps: string[] }> = {
  oneplus: {
    brand: '一加/OPPO/Realme',
    steps: [
      '打开「设置」→「电池」',
      '点击「更多电池设置」',
      '关闭「智能耗电保护」',
      '返回「电池」→「应用耗电管理」',
      '找到当前浏览器 → 设为「不限制」',
      '返回「设置」→「应用管理」→ 找到浏览器',
      '点击「允许后台运行」或「锁定后台」',
    ],
  },
  huawei: {
    brand: '华为/荣耀',
    steps: [
      '打开「设置」→「电池」',
      '点击「更多电池设置」→ 关闭「智能省电模式」',
      '返回「电池」→「启动管理」',
      '找到当前浏览器 → 关闭自动管理 → 开启「允许后台活动」',
    ],
  },
  xiaomi: {
    brand: '小米/Redmi',
    steps: [
      '打开「设置」→「电池与性能」',
      '点击右上角齿轮 →「应用智能省电」',
      '找到当前浏览器 → 选择「无限制」',
      '返回「设置」→「应用设置」→「应用管理」',
      '找到浏览器 →「省电策略」→ 选择「无限制」',
    ],
  },
  vivo: {
    brand: 'vivo',
    steps: [
      '打开「设置」→「电池」',
      '点击「后台高耗电」→ 打开浏览器的开关',
      '返回「设置」→「应用与权限」→「权限管理」',
      '找到浏览器 → 开启「允许后台运行」',
    ],
  },
  samsung: {
    brand: '三星',
    steps: [
      '打开「设置」→「电池和设备维护」→「电池」',
      '点击「后台使用限制」',
      '找到浏览器 → 从限制列表中移除',
    ],
  },
  meizu: {
    brand: '魅族',
    steps: [
      '打开「设置」→「电量管理」',
      '找到浏览器 → 选择「不限制后台」',
    ],
  },
  generic: {
    brand: 'Android',
    steps: [
      '打开「设置」→「电池」或「电源管理」',
      '找到当前浏览器应用',
      '将浏览器设为「不限制后台」或「允许后台运行」',
    ],
  },
};

const GUIDE_DISMISSED_KEY = 'android_battery_guide_dismissed';
const GUIDE_DISMISS_EXPIRY = 7 * 24 * 60 * 60 * 1000; // 7 days

/**
 * 静音音频保活 — 后台播放无声音频防止 Android 系统杀进程
 */
export function useSilentAudioKeepAlive() {
  const audioRef = useRef<HTMLAudioElement | null>(null);
  const ctxRef = useRef<AudioContext | null>(null);

  useEffect(() => {
    if (!isAndroid() || isNativeApp()) return;

    let started = false;
    const startSilentAudio = () => {
      if (started) return;
      started = true;
      try {
        const ctx = new AudioContext();
        ctxRef.current = ctx;
        const oscillator = ctx.createOscillator();
        const gain = ctx.createGain();
        gain.gain.value = 0.001; // nearly silent
        oscillator.connect(gain);
        gain.connect(ctx.destination);
        oscillator.start();
        console.log('[KeepAlive] 静音音频已启动');
      } catch {
        console.log('[KeepAlive] 静音音频启动失败');
      }
    };

    document.addEventListener('touchstart', startSilentAudio, { once: true });
    document.addEventListener('click', startSilentAudio, { once: true });

    return () => {
      document.removeEventListener('touchstart', startSilentAudio);
      document.removeEventListener('click', startSilentAudio);
      if (ctxRef.current) {
        ctxRef.current.close().catch(() => {});
        ctxRef.current = null;
      }
      if (audioRef.current) {
        audioRef.current.pause();
        audioRef.current = null;
      }
    };
  }, []);
}

/**
 * Android 电池优化引导
 */
export function useAndroidBatteryGuide() {
  const [showGuide, setShowGuide] = useState(false);
  const [guideData, setGuideData] = useState<{ brand: string; steps: string[] } | null>(null);

  useEffect(() => {
    if (!isAndroid() || isNativeApp()) return;

    const dismissed = localStorage.getItem(GUIDE_DISMISSED_KEY);
    if (dismissed) {
      const ts = parseInt(dismissed, 10);
      if (Date.now() - ts < GUIDE_DISMISS_EXPIRY) return;
    }

    const brand = getAndroidBrand();
    if (!brand) return;
    const data = BATTERY_GUIDE[brand] || BATTERY_GUIDE.generic;
    setGuideData(data);
    setTimeout(() => setShowGuide(true), 2000);
  }, []);

  const dismiss = useCallback((dontShowAgain: boolean) => {
    setShowGuide(false);
    if (dontShowAgain) {
      localStorage.setItem(GUIDE_DISMISSED_KEY, String(Date.now()));
    }
  }, []);

  return { showGuide, guideData, dismiss };
}
