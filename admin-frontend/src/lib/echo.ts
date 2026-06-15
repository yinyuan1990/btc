import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import io from 'socket.io-client';

// 设置全局 Socket.IO
if (typeof window !== 'undefined') {
  (window as any).io = io;
}

// 声明全局类型
declare global {
  interface Window {
    Pusher: typeof Pusher;
    Echo: Echo;
  }
}

// 设置全局Pusher
if (typeof window !== 'undefined') {
  window.Pusher = Pusher;
}

let echoInstance: Echo | null = null;

/**
 * 获取Echo实例（单例模式）
 */
export function getEcho(token?: string): Echo {
  if (typeof window === 'undefined') {
    throw new Error('Echo can only be initialized in browser environment');
  }

  if (!echoInstance) {
    const wsHost = import.meta.env.VITE_WEBSOCKET_HOST || window.location.hostname;
    const wsPort = import.meta.env.VITE_WEBSOCKET_PORT || '6001';
    const wsUrl = `http://${wsHost}:${wsPort}`;
    const authUrl = `http://${wsHost}:8000/api/broadcasting/auth`;

    echoInstance = new Echo({
      broadcaster: 'socket.io',
      host: wsUrl,
      authEndpoint: authUrl,
      auth: {
        headers: {
          Authorization: token ? `Bearer ${token}` : '',
          Accept: 'application/json',
        },
      },
      transports: ['websocket', 'polling'],
    });

    window.Echo = echoInstance;
  }

  // 更新token
  if (token && echoInstance.options.auth) {
    echoInstance.options.auth.headers = {
      Authorization: `Bearer ${token}`,
      Accept: 'application/json',
    };
  }

  return echoInstance;
}

/**
 * 断开Echo连接
 */
export function disconnectEcho(): void {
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
    onMessage(e);
  });

  // 返回取消订阅函数
  return () => {
    channel.stopListening('NewChatMessage');
    echo.leave(`order.${orderId}`);
  };
}

export default getEcho;

/**
 * 监听客服消息管理端频道
 */
export function listenToCustomerServiceAdmin(
  token: string,
  onMessage: (data: any) => void
): () => void {
  const echo = getEcho(token);

  // 订阅私有频道
  const channel = echo.private('customer-service-admin');

  // 监听新消息事件
  channel.listen('NewCustomerServiceMessageToAdmin', (e: any) => {
    console.log('管理端收到客服消息:', e);
    onMessage(e);
  });

  // 返回取消订阅函数
  return () => {
    channel.stopListening('NewCustomerServiceMessageToAdmin');
    echo.leave('customer-service-admin');
  };
}
