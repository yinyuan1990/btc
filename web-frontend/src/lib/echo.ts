import Echo from 'laravel-echo';
import io from 'socket.io-client';

if (typeof window !== 'undefined') {
  (window as any).io = io;
}

let echoInstance: Echo | null = null;
let reconnectTimer: ReturnType<typeof setTimeout> | null = null;
let reconnectAttempts = 0;
let heartbeatTimer: ReturnType<typeof setInterval> | null = null;
let lastPongAt = 0;
const MAX_RECONNECT_DELAY = 30000;
const HEARTBEAT_INTERVAL = 25000;
const HEARTBEAT_TIMEOUT = 10000;

function getReconnectDelay(): number {
  const delay = Math.min(1000 * Math.pow(2, reconnectAttempts), MAX_RECONNECT_DELAY);
  return delay + Math.random() * 1000;
}

function startHeartbeat() {
  stopHeartbeat();
  lastPongAt = Date.now();
  heartbeatTimer = setInterval(() => {
    const socket = echoInstance?.connector?.socket;
    if (!socket) return;
    if (!socket.connected) {
      console.log('[WS-Heartbeat] 连接已断开，触发重连');
      forceReconnect();
      return;
    }
    if (Date.now() - lastPongAt > HEARTBEAT_INTERVAL + HEARTBEAT_TIMEOUT) {
      console.log('[WS-Heartbeat] 心跳超时，强制重连');
      socket.disconnect();
      forceReconnect();
      return;
    }
    socket.emit('ping');
  }, HEARTBEAT_INTERVAL);
}

function stopHeartbeat() {
  if (heartbeatTimer) {
    clearInterval(heartbeatTimer);
    heartbeatTimer = null;
  }
}

function forceReconnect() {
  reconnectAttempts = 0;
  if (reconnectTimer) {
    clearTimeout(reconnectTimer);
    reconnectTimer = null;
  }
  const socket = echoInstance?.connector?.socket;
  if (socket && !socket.connected) {
    console.log('[WS] 强制重连...');
    socket.connect();
  }
}

/**
 * 获取Echo实例（单例模式，含断线重连 + 心跳 + 前后台切换重连）
 */
export function getEcho(token?: string): Echo {
  if (typeof window === 'undefined') {
    throw new Error('Echo can only be initialized in browser environment');
  }

  if (!echoInstance) {
    echoInstance = new Echo({
      broadcaster: 'socket.io',
      host: 'https://longlinks.io',
      transports: ['websocket'],
      secure: true,
      authEndpoint: '/api/broadcasting/auth',
      auth: {
        headers: {
          Authorization: token ? `Bearer ${token}` : '',
        },
      },
    });

    window.Echo = echoInstance;

    const socket = echoInstance.connector?.socket;
    if (socket) {
      socket.on('connect', () => {
        console.log('[WS] 已连接');
        reconnectAttempts = 0;
        lastPongAt = Date.now();
        startHeartbeat();
      });

      socket.on('disconnect', (reason: string) => {
        console.warn('[WS] 断开:', reason);
        stopHeartbeat();
        if (reason === 'io server disconnect' || reason === 'transport close') {
          scheduleReconnect(token);
        }
      });

      socket.on('connect_error', () => {
        console.warn('[WS] 连接失败，准备重连...');
        stopHeartbeat();
        scheduleReconnect(token);
      });

      socket.on('pong', () => {
        lastPongAt = Date.now();
      });
    }

    setupVisibilityHandler();
  }

  if (token && echoInstance.options.auth) {
    echoInstance.options.auth.headers = {
      Authorization: `Bearer ${token}`,
    };
  }

  return echoInstance;
}

let visibilityHandlerAttached = false;
function setupVisibilityHandler() {
  if (visibilityHandlerAttached || typeof document === 'undefined') return;
  visibilityHandlerAttached = true;

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState !== 'visible') return;
    console.log('[WS] 页面回前台，检查连接...');
    const socket = echoInstance?.connector?.socket;
    if (!socket || !socket.connected) {
      console.log('[WS] 连接已断开，立即重连');
      forceReconnect();
    } else {
      lastPongAt = Date.now();
      startHeartbeat();
    }
  });

  window.addEventListener('online', () => {
    console.log('[WS] 网络恢复，检查连接...');
    const socket = echoInstance?.connector?.socket;
    if (!socket || !socket.connected) {
      forceReconnect();
    }
  });
}

function scheduleReconnect(token?: string) {
  if (reconnectTimer) return;
  const delay = getReconnectDelay();
  reconnectAttempts++;
  console.log(`[WS] ${(delay / 1000).toFixed(1)}s 后重连 (第${reconnectAttempts}次)`);
  reconnectTimer = setTimeout(() => {
    reconnectTimer = null;
    if (echoInstance?.connector?.socket && !echoInstance.connector.socket.connected) {
      console.log('[WS] 尝试重连...');
      echoInstance.connector.socket.connect();
    }
  }, delay);
}

/**
 * 断开Echo连接
 */
export function disconnectEcho(): void {
  if (reconnectTimer) {
    clearTimeout(reconnectTimer);
    reconnectTimer = null;
  }
  reconnectAttempts = 0;
  if (echoInstance) {
    echoInstance.disconnect();
    echoInstance = null;
  }
}

/**
 * 监听订单聊天频道
 */
export function listenToOrderChat(
  orderId: number,
  token: string,
  onMessage: (message: any) => void
): () => void {
  const echo = getEcho(token);

  // 订阅私有频道
  const channel = echo.private(`order.${orderId}`);

  // 监听新消息事件
  channel.listen('NewChatMessage', (e: any) => {
    console.log('收到新消息:', e);
    onMessage(e.message);
  });

  // 返回取消订阅函数
  return () => {
    channel.stopListening('NewChatMessage');
    echo.leave(`order.${orderId}`);
  };
}

/**
 * 监听订单状态变更
 */
export function listenToOrderStatus(
  orderId: number,
  token: string,
  onStatusChange: (data: any) => void
): () => void {
  const echo = getEcho(token);

  const channel = echo.private(`order.${orderId}`);

  channel.listen('OrderStatusChanged', (e: any) => {
    console.log('订单状态变更:', e);
    onStatusChange(e);
  });

  return () => {
    channel.stopListening('OrderStatusChanged');
    echo.leave(`order.${orderId}`);
  };
}

/**
 * 监听客服消息频道
 */
export function listenToCustomerService(
  userId: number,
  token: string,
  onMessage: (message: any) => void
): () => void {
  const echo = getEcho(token);

  // 订阅私有频道
  const channel = echo.private(`customer-service.${userId}`);

  console.log(`✅ 订阅客服频道: customer-service.${userId}`);

  // 添加频道订阅成功回调
  channel.subscribed(() => {
    console.log(`🎉 客服频道订阅成功: customer-service.${userId}`);
  });

  channel.error((error: any) => {
    console.error('❌ 客服频道订阅失败:', error);
  });

  // 直接在Socket.IO层面监听（确保能收到消息）
  if (echo.connector && echo.connector.socket) {
    const socket = echo.connector.socket;
    
    // 监听正确的事件名称
    socket.on('NewCustomerServiceMessage', (channelName: string, data: any) => {
      console.log('='.repeat(50));
      console.log('🎊🎊🎊 用户端收到客服回复！');
      console.log('='.repeat(50));
      console.log('频道:', channelName);
      console.log('消息内容:', data);
      console.log('='.repeat(50));
      
      if (data && data.message) {
        onMessage(data.message);
      }
    });
  }

  // 使用Laravel Echo的标准监听（作为备用）
  channel.listen('NewCustomerServiceMessage', (e: any) => {
    console.log('📨 Laravel Echo收到客服消息:', e);
    if (e && e.message) {
      onMessage(e.message);
    }
  });

  // 返回取消订阅函数
  return () => {
    console.log(`🔌 取消订阅客服频道: customer-service.${userId}`);
    if (echo.connector && echo.connector.socket) {
      echo.connector.socket.off('NewCustomerServiceMessage');
    }
    channel.stopListening('NewCustomerServiceMessage');
    echo.leave(`customer-service.${userId}`);
  };
}

/**
 * 监听用户频道的订单状态变更和余额变更
 */
export function listenToUserNotifications(
  userId: number,
  token: string,
  callbacks: {
    onOrderStatus?: (data: any) => void;
    onBalanceChange?: (data: any) => void;
  }
): () => void {
  const echo = getEcho(token);
  const channel = echo.private(`user.${userId}`);

  if (callbacks.onOrderStatus) {
    channel.listen('.OrderStatusChanged', (e: any) => {
      console.log('订单状态变更推送:', e);
      callbacks.onOrderStatus!(e);
    });
  }

  if (callbacks.onBalanceChange) {
    channel.listen('.BalanceChanged', (e: any) => {
      console.log('余额变更推送:', e);
      callbacks.onBalanceChange!(e);
    });
  }

  return () => {
    if (callbacks.onOrderStatus) {
      channel.stopListening('.OrderStatusChanged');
    }
    if (callbacks.onBalanceChange) {
      channel.stopListening('.BalanceChanged');
    }
  };
}

/**
 * 供 Native 层定时调用，检查 WebSocket 连接状态并触发重连。
 * Android KeepAliveService 每 20s evaluateJavascript 调用一次。
 */
if (typeof window !== 'undefined') {
  (window as any).__OTC_WS_KEEPALIVE = function (): string {
    try {
      if (!echoInstance?.connector?.socket) return 'no-instance';
      const socket = echoInstance.connector.socket;
      if (socket.connected) {
        return 'connected';
      }
      console.log('[OTC-WS-Keepalive] WebSocket offline, forcing reconnect…');
      reconnectAttempts = 0;
      if (reconnectTimer) {
        clearTimeout(reconnectTimer);
        reconnectTimer = null;
      }
      socket.connect();
      return 'reconnecting';
    } catch (e: any) {
      return 'error:' + (e.message || e);
    }
  };
}

export default getEcho;
