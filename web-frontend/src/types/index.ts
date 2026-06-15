// 用户信息
export interface User {
  id: number;
  user_id: number;
  phone: string;
  email?: string;
  username: string;
  avatar?: string;
  isMerchant: boolean;
  merchantId?: number;
  is_frozen?: boolean;
  freeze_until?: string;
  freeze_reason?: string;
  status?: number;
}

// 用户角色
export type UserRole = 'member' | 'merchant';

// 会员资产
export interface MemberAsset {
  usdtBalance: string;
  usdtFrozen: string;
  usdtAvailable: string;
}

// 承兑商挂单
export interface MerchantListing {
  id: number;
  merchantId: number;
  type: 1 | 2; // 1=买入 2=卖出
  price: string;
  minAmount: string;
  maxAmount: string;
  availableAmount: string;
  status: number;
  merchant: {
    id: number;
    userId: number;
    totalTradeCount: number;
    user: {
      nickname: string;
      avatar?: string;
    };
  };
}

// 订单状态
export enum OrderStatus {
  PENDING = 0,      // 待付款
  PAID = 1,         // 已付款
  COMPLETED = 2,    // 已完成
  CANCELLED = 3,    // 已取消
  ARBITRATING = 4,  // 仲裁中
}

// 托管订单
export interface EscrowOrder {
  id: number;
  orderNo: string;
  memberId: number;
  merchantId: number;
  orderType: 1 | 2; // 1=客户买U 2=客户卖U
  isMerchant?: boolean;
  source?: string;
  usdtAmount: string;
  cnyAmount: string;
  price: string;
  status: OrderStatus;
  timeoutAt?: string;
  lockedAt?: string;
  paidAt?: string;
  completedAt?: string;
  createdAt: string;
  txid?: string; // 链上交易哈希
  merchant: {
    id: number;
    user: {
      nickname: string;
      username: string;
    };
  };
  member?: {
    user: {
      nickname: string;
      username: string;
    };
  };
}

// 聊天消息类型
export enum MessageType {
  TEXT = 1,
  IMAGE = 2,
  SYSTEM = 3,
}

// 聊天消息
export interface ChatMessage {
  id: number;
  orderId: number;
  senderId: number;
  senderType: 1 | 2 | 3; // 1=会员 2=承兑商 3=系统
  msgType: MessageType;
  content: string;
  fileUrl?: string;
  isRead: boolean;
  createdAt: string;
}

// 汇率信息
export interface ExchangeRate {
  baseRate: string;
  floatRate: string;
  finalRate: string;
  updatedAt: string;
}

// 收款方式
export interface PaymentMethod {
  id: number;
  type: 'bank' | 'alipay' | 'wechat';
  bankName?: string;
  accountNo: string;
  accountName: string;
  qrCode?: string;
}

// 客服工单
export interface CustomerServiceTicket {
  id: number;
  ticketNo: string;
  userId: number;
  issueType: 'order' | 'account' | 'payment' | 'other';
  orderId?: number;
  title: string;
  content: string;
  images?: string[];
  status: 0 | 1 | 2 | 3; // 0=待处理 1=处理中 2=已完成 3=已关闭
  createdAt: string;
  updatedAt: string;
}

// 客服消息（扩展自聊天消息，但 orderId 可选）
export interface CustomerServiceMessage {
  id: number;
  orderId?: number;
  senderId: number;
  senderType: 1 | 2 | 3; // 1=会员 2=承兑商 3=系统
  msgType: MessageType;
  content: string;
  fileUrl?: string;
  isRead: boolean;
  createdAt: string;
}

// API 响应
export interface ApiResponse<T = unknown> {
  code: number;
  message: string;
  data: T;
}

// 分页数据 (Laravel格式)
export interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number;
  to: number;
}
