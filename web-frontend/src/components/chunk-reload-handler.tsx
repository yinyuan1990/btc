'use client';

import { useEffect } from 'react';

const RELOAD_FLAG = 'otc_chunk_reload_once';
const RELOAD_AT_KEY = 'otc_chunk_reload_at';
const RELOAD_COUNT_KEY = 'otc_chunk_reload_count';
const RELOAD_COOLDOWN_MS = 30 * 1000;
const MAX_HARD_RELOADS = 3;

function isChunkLoadError(value: unknown): boolean {
  const message =
    value instanceof Error
      ? `${value.name || ''} ${value.message || ''}`
      : String(value || '');
  return (
    message.includes('ChunkLoadError') ||
    message.includes('Loading chunk') ||
    message.includes("Importing a module script failed") ||
    message.includes("Failed to fetch dynamically imported module")
  );
}

async function purgeAllCaches() {
  try {
    if ('caches' in window) {
      const keys = await caches.keys();
      await Promise.all(keys.map((k) => caches.delete(k)));
    }
  } catch {}
  try {
    if ('serviceWorker' in navigator) {
      const regs = await navigator.serviceWorker.getRegistrations();
      await Promise.all(regs.map((r) => r.unregister()));
    }
  } catch {}
}

function reloadOnce() {
  let count = 0;
  try {
    const last = Number(sessionStorage.getItem(RELOAD_AT_KEY) || '0');
    if (sessionStorage.getItem(RELOAD_FLAG) === '1' && Date.now() - last < RELOAD_COOLDOWN_MS) {
      return;
    }
    count = Number(sessionStorage.getItem(RELOAD_COUNT_KEY) || '0');
    if (count >= MAX_HARD_RELOADS) {
      console.error('[OTC-ChunkReload] reached MAX_HARD_RELOADS, give up to avoid loop');
      return;
    }
    sessionStorage.setItem(RELOAD_FLAG, '1');
    sessionStorage.setItem(RELOAD_AT_KEY, String(Date.now()));
    sessionStorage.setItem(RELOAD_COUNT_KEY, String(count + 1));
  } catch {}

  const url = new URL(window.location.href);
  url.searchParams.set('chunk_reload', String(Date.now()));
  url.searchParams.set('v', String(count + 1));
  const target = url.toString();
  console.warn('[OTC-ChunkReload] reloading -> ' + target);

  void purgeAllCaches().finally(() => {
    try {
      window.location.replace(target);
    } catch {
      window.location.href = target;
    }
  });
}

function patchWebpackLoader() {
  const w = window as unknown as {
    __webpack_require__?: { l?: (url: string, done: (e?: unknown) => void, key?: unknown, chunkId?: unknown) => void };
  };
  const req = w.__webpack_require__;
  if (!req || !req.l || (req.l as { __otcPatched?: boolean }).__otcPatched) return;
  const orig = req.l.bind(req);
  const MAX_RETRIES = 2;
  const RETRY_BASE_MS = 400;

  const wrapped = function patchedLoad(url: string, done: (e?: unknown) => void, key?: unknown, chunkId?: unknown) {
    let attempts = 0;

    const tryLoad = () => {
      // 给 chunk URL 加随机后缀避免命中失败请求的浏览器缓存
      const retryUrl = attempts === 0 ? url : url + (url.includes('?') ? '&' : '?') + 'cb=' + Date.now();
      return orig(retryUrl, function patchedDone(err?: unknown) {
        if (err && attempts < MAX_RETRIES) {
          attempts += 1;
          console.warn('[PERF] chunk load failed, retry #' + attempts + ' -> ' + url);
          // 上次失败的 <script> 节点要先移除，否则 webpack 内部状态不会重试
          try {
            const scripts = document.querySelectorAll('script[src*="' + url.split('?')[0].split('/').pop() + '"]');
            scripts.forEach((s) => s.parentNode?.removeChild(s));
          } catch {}
          setTimeout(tryLoad, RETRY_BASE_MS * attempts);
          return;
        }

        if (err) {
          console.error('[PERF] chunk load failed after ' + attempts + ' retries, full reload: ' + url);
          reloadOnce();
        }

        try {
          done(err);
        } catch (e) {
          reloadOnce();
          throw e;
        }
      }, key, chunkId);
    };

    return tryLoad();
  };
  (wrapped as { __otcPatched?: boolean }).__otcPatched = true;
  req.l = wrapped;
}

export function ChunkReloadHandler() {
  useEffect(() => {
    try {
      const last = Number(sessionStorage.getItem(RELOAD_AT_KEY) || '0');
      if (Date.now() - last > RELOAD_COOLDOWN_MS) {
        sessionStorage.removeItem(RELOAD_FLAG);
        // 冷却期外重置计数，避免长时间使用后还卡在 MAX_HARD_RELOADS
        sessionStorage.removeItem(RELOAD_COUNT_KEY);
      }
    } catch {}

    patchWebpackLoader();

    const onError = (event: ErrorEvent) => {
      if (isChunkLoadError(event.error) || isChunkLoadError(event.message)) {
        reloadOnce();
      }
    };

    const onUnhandledRejection = (event: PromiseRejectionEvent) => {
      if (isChunkLoadError(event.reason)) {
        reloadOnce();
      }
    };

    // iOS WKWebView BFCache 复活：若上次离开页面时 SPA 已经报过 ChunkLoadError，
    // 重新展示同一份内存里的 stale HTML 仍会引用失效 chunk，必须强制重新拉 HTML
    const onPageShow = (event: PageTransitionEvent) => {
      if (event.persisted) {
        try {
          const last = Number(sessionStorage.getItem(RELOAD_AT_KEY) || '0');
          if (last && Date.now() - last < 5 * 60 * 1000) {
            console.warn('[OTC-ChunkReload] BFCache restored after recent chunk error, force reload');
            reloadOnce();
          }
        } catch {}
      }
    };

    window.addEventListener('error', onError);
    window.addEventListener('unhandledrejection', onUnhandledRejection);
    window.addEventListener('pageshow', onPageShow);

    return () => {
      window.removeEventListener('error', onError);
      window.removeEventListener('unhandledrejection', onUnhandledRejection);
      window.removeEventListener('pageshow', onPageShow);
    };
  }, []);

  return null;
}
