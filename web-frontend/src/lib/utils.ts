import { type ClassValue, clsx } from "clsx";
import { twMerge } from "tailwind-merge";

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

/**
 * 复制到剪贴板。HTTP / 非安全上下文下 Clipboard API 常不可用，需 fallback。
 * 在 Dialog 内点击触发时，fallback 必须 focus + setSelectionRange，否则部分浏览器复制为空。
 */
export async function copyToClipboard(text: string): Promise<boolean> {
  const value = text?.trim() ?? '';
  if (!value) return false;

  if (navigator.clipboard && window.isSecureContext) {
    try {
      await navigator.clipboard.writeText(value);
      return true;
    } catch {
      /* fall through */
    }
  }

  const textarea = document.createElement('textarea');
  textarea.value = value;
  textarea.setAttribute('readonly', '');
  textarea.setAttribute('aria-hidden', 'true');
  textarea.style.position = 'fixed';
  textarea.style.top = '0';
  textarea.style.left = '0';
  textarea.style.width = '1px';
  textarea.style.height = '1px';
  textarea.style.padding = '0';
  textarea.style.margin = '0';
  textarea.style.border = 'none';
  textarea.style.outline = 'none';
  textarea.style.boxShadow = 'none';
  textarea.style.background = 'transparent';
  textarea.style.opacity = '0';
  textarea.style.zIndex = '-1';

  document.body.appendChild(textarea);
  try {
    textarea.focus({ preventScroll: true });
    textarea.select();
    textarea.setSelectionRange(0, value.length);
    const ok = document.execCommand('copy');
    return ok;
  } catch {
    return false;
  } finally {
    document.body.removeChild(textarea);
  }
}

// 格式化金额（保留2位小数）
export function formatAmount(amount: string | number, decimals = 2): string {
  if (amount === undefined || amount === null || amount === '') return '0.00';
  const num = typeof amount === 'string' ? parseFloat(amount) : amount;
  if (isNaN(num)) return '0.00';
  return num.toFixed(decimals);
}

// 格式化 USDT 金额（保留4位小数）
export function formatUsdt(amount: string | number): string {
  return formatAmount(amount, 4);
}

// 格式化 CNY 金额
export function formatCny(amount: string | number): string {
  return `¥${formatAmount(amount, 2)}`;
}

// 计算 CNY 金额
export function calculateCny(usdt: string | number, price: string | number): string {
  if (usdt === undefined || usdt === null || usdt === '') return '0.00';
  if (price === undefined || price === null || price === '') return '0.00';
  const usdtNum = typeof usdt === 'string' ? parseFloat(usdt) : usdt;
  const priceNum = typeof price === 'string' ? parseFloat(price) : price;
  if (isNaN(usdtNum) || isNaN(priceNum)) return '0.00';
  return (usdtNum * priceNum).toFixed(2);
}

// 格式化时间
export function formatTime(dateStr: string): string {
  if (!dateStr) return '-';
  const normalized = dateStr.replace(' ', 'T').replace(/\.000000Z$/, '+08:00');
  const hasTimezone = /[Z+\-]\d{2}/.test(normalized);
  const date = new Date(hasTimezone ? normalized : normalized + '+08:00');
  if (isNaN(date.getTime())) return dateStr;
  return date.toLocaleString('zh-CN', {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  });
}

// 格式化倒计时
export function formatCountdown(seconds: number): string {
  const mins = Math.floor(seconds / 60);
  const secs = seconds % 60;
  return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
}

// 订单状态文本（与后端 EscrowOrder 状态码一致：0-5）
export function getOrderStatusText(status: number): string {
  const statusMap: Record<number, string> = {
    0: '待匹配',
    1: '待付款',
    2: '已付款',
    3: '已完成',
    4: '已取消',
    5: '仲裁中',
  };
  return statusMap[status] || '未知';
}

// 订单状态颜色
export function getOrderStatusColor(status: number): string {
  const colorMap: Record<number, string> = {
    0: 'text-yellow-500',
    1: 'text-orange-500',
    2: 'text-blue-500',
    3: 'text-green-600',
    4: 'text-gray-400',
    5: 'text-red-500',
  };
  return colorMap[status] || 'text-foreground';
}

// 支付方式文本
export function getPaymentMethodText(method: string): string {
  const map: Record<string, string> = {
    bank: '银行卡',
    alipay: '支付宝',
    wechat: '微信',
  };
  return map[method] || method || '未知';
}

// 隐藏手机号中间4位
export function maskPhone(phone: string): string {
  if (phone.length !== 11) return phone;
  return `${phone.slice(0, 3)}****${phone.slice(7)}`;
}

// 隐藏银行卡号
export function maskBankCard(cardNo: string): string {
  if (cardNo.length < 8) return cardNo;
  return `${cardNo.slice(0, 4)} **** **** ${cardNo.slice(-4)}`;
}
