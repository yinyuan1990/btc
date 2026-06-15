'use client';

import { useEffect, useMemo, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useMutation, useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { formatAmount } from '@/lib/utils';
import { createOrder } from '@/lib/api/order';
import { useToast } from '@/components/ui/use-toast';
import { ArrowDown, ArrowUp, ChevronDown, ChevronUp, Construction } from 'lucide-react';

type PaymentMethod = 'alipay' | 'bank' | 'wechat';

const METHOD_LABEL: Record<PaymentMethod, string> = {
  alipay: '支付宝',
  bank: '银行卡',
  wechat: '微信支付',
};

// 付款方式数据接口
interface PaymentMethodData {
  method: PaymentMethod;
  name: string;
  price: number | null; // 单价（CNY/USDT），null表示暂无报价
  listingId: number | null;
  merchantId: number | null;
  merchantName: string | null;
  minAmount: number | null;
  maxAmount: number | null;
  availableAmount: number | null;
  isOnline: boolean;
  hasListing: boolean;
  paymentAccount?: {
    accountName: string; // 脱敏姓名
    accountNumber: string; // 脱敏账号
    bankName?: string | null;
    bankBranch?: string | null;
    qrCodeUrl?: string | null;
  } | null;
}

export default function C2CPage() {
  const router = useRouter();
  const { toast } = useToast();

  const mountAtRef = useRef<number>(0);
  if (mountAtRef.current === 0 && typeof performance !== 'undefined') {
    mountAtRef.current = performance.now();
    console.log('[PERF] c2c mount-start');
  }
  useEffect(() => {
    const el = performance.now() - mountAtRef.current;
    console.log(`[PERF] c2c first-paint took ${Math.round(el)}ms`);
  }, []);
  const [side, setSide] = useState<'buy' | 'sell'>('buy');
  // buy: 输入CNY；sell: 输入USDT（更贴近C2C交互）
  const [payCny, setPayCny] = useState('10000');
  const [sellUsdt, setSellUsdt] = useState('25');
  const [selectedMethod, setSelectedMethod] = useState<PaymentMethod>('alipay');
  const [showMethods, setShowMethods] = useState(true);
  const [expandedMethods, setExpandedMethods] = useState<Set<PaymentMethod>>(new Set());
  const [showPreview, setShowPreview] = useState(false);
  const [isRateLocked, setIsRateLocked] = useState(false);
  const [lockSecondsLeft, setLockSecondsLeft] = useState(12);
  const [lockedData, setLockedData] = useState<{
    rate: number;
    listing: any;
    method: PaymentMethod;
    cny: number;
    usdt: number;
    methodData: PaymentMethodData;
  } | null>(null);
  const prevRateRef = useRef<number | null>(null);
  const [ratePulse, setRatePulse] = useState<'up' | 'down' | null>(null);
  const countdownTimerRef = useRef<NodeJS.Timeout | null>(null);

  // 订单类型由后端根据撮合结果决定，这里只区分买/卖方向供报价使用
  const orderType = side === 'buy' ? 2 : 1; // buy=会员买入，sell=会员卖出（仅用于获取对应方向的市场报价）

  // 使用新接口获取付款方式列表
  const { data: paymentMethodsData, isLoading: isLoadingMethods, error: methodsError, refetch: refetchPaymentMethods } = useQuery({
    queryKey: ['c2c-payment-methods', orderType],
    queryFn: async () => {
      try {
        const res = await api.get('/escrow/c2c/getPaymentMethods', {
          params: { order_type: orderType },
        });
        // API 拦截器已经返回了 response.data，所以 res 就是 { code, data, message }
        // 如果 code === 0，data 就是实际数据
        const responseData = (res as any).data || (res as any) || {};
        const methods = responseData.methods || [];
        
        console.log('付款方式数据:', {
          responseData,
          methods,
          baseRate: responseData.baseRate,
        });
        
        return {
          methods: methods as PaymentMethodData[],
          baseRate: responseData.baseRate || 0,
          markupPercent: responseData.markupPercent || 0,
        };
      } catch (error) {
        console.error('获取付款方式失败:', error);
        throw error;
      }
    },
    refetchInterval: 30_000,
    refetchIntervalInBackground: false,
    staleTime: 15_000,
    retry: 2,
  });

  const paymentMethods = paymentMethodsData?.methods || [];
  const currentMethodData = paymentMethods.find((m) => m.method === selectedMethod);

  useEffect(() => {
    if (paymentMethodsData) {
      const el = performance.now() - mountAtRef.current;
      console.log(`[PERF] c2c paymentMethods loaded after ${Math.round(el)}ms (count=${paymentMethods.length})`);
    }
  }, [paymentMethodsData, paymentMethods.length]);

  useEffect(() => {
    if (methodsError) {
      console.log('[PERF] c2c paymentMethods ERROR: ' + (methodsError as any)?.message);
    }
  }, [methodsError]);

  // 汇率变化提示（轻量动画）
  useEffect(() => {
    const baseRate = paymentMethodsData?.baseRate || 0;
    if (!baseRate) return;
    if (prevRateRef.current === null) {
      prevRateRef.current = baseRate;
      return;
    }
    if (baseRate > prevRateRef.current) setRatePulse('up');
    if (baseRate < prevRateRef.current) setRatePulse('down');
    prevRateRef.current = baseRate;
    const t = setTimeout(() => setRatePulse(null), 600);
    return () => clearTimeout(t);
  }, [paymentMethodsData?.baseRate]);

  // 如果汇率已锁定，使用锁定数据；否则使用实时数据
  // 如果没有当前方式的数据，尝试使用基础汇率
  const currentPrice = isRateLocked && lockedData 
    ? lockedData.rate 
    : (currentMethodData?.price ?? paymentMethodsData?.baseRate ?? 0);
  const currentMethod = isRateLocked && lockedData ? lockedData.method : selectedMethod;
  
  // 计算金额（如果锁定则使用锁定金额，否则实时计算）
  const cny = isRateLocked && lockedData 
    ? lockedData.cny 
    : (side === 'buy' ? Number(payCny || 0) : (currentPrice > 0 ? Number(sellUsdt || 0) * currentPrice : 0));
  const usdt = isRateLocked && lockedData 
    ? lockedData.usdt 
    : (side === 'buy' ? (currentPrice > 0 ? Number(payCny || 0) / currentPrice : 0) : Number(sellUsdt || 0));
  
  // 显示用的价格
  const displayPrice = currentPrice;

  // 当前支付方式对应的总体市场报价信息（由系统撮合承兑商，不让用户手动点名承兑商）
  const displayListing = currentMethodData && currentMethodData.hasListing ? {
    // 这里的 listingId/merchantId 仅作为后端撮合参考，前端不展示承兑商列表供用户选择
    id: currentMethodData.listingId!,
    merchant_id: currentMethodData.merchantId!,
    price: currentMethodData.price!,
    min_amount: currentMethodData.minAmount!,
    max_amount: currentMethodData.maxAmount!,
    available_amount: currentMethodData.availableAmount!,
    // 不在下单前让用户根据具体承兑商做选择，成交后在订单详情里再展示匹配到的承兑商信息
    merchant: {
      user: {
        username: currentMethodData.merchantName || '系统撮合承兑商',
      },
    },
  } : null;

  // 金额是否在挂单限额内
  const amountWarning = useMemo(() => {
    if (!displayListing || !currentMethodData?.hasListing) return null;
    const orderCny = cny;
    const orderUsdt = usdt;
    const minCny = Number(displayListing.min_amount || 0);
    const maxCny = Number(displayListing.max_amount || 0);
    const availUsdt = Number(displayListing.available_amount || 0);
    if (orderCny <= 0) return null;
    if (minCny > 0 && orderCny < minCny) return `最低限额 ${minCny} CNY`;
    if (maxCny > 0 && orderCny > maxCny) return `最高限额 ${maxCny} CNY，请减少金额`;
    if (availUsdt > 0 && orderUsdt > availUsdt) return `可用额度不足（剩余 ${availUsdt} USDT），请减少数量`;
    return null;
  }, [displayListing, currentMethodData, cny, usdt]);

  // "最优价格"标识：买入取最低价，卖出取最高价
  const bestMethod = useMemo(() => {
    const entries = paymentMethods
      .filter((m) => m.hasListing && m.price !== null && m.price > 0)
      .map((m) => ({ m: m.method, p: m.price! }));
    if (entries.length === 0) return null;
    if (side === 'buy') {
      return entries.reduce((a, b) => (b.p < a.p ? b : a)).m;
    }
    return entries.reduce((a, b) => (b.p > a.p ? b : a)).m;
  }, [paymentMethods, side]);

  // 汇率锁定倒计时（12秒）
  useEffect(() => {
    if (!isRateLocked) {
      // 清除定时器
      if (countdownTimerRef.current) {
        clearInterval(countdownTimerRef.current);
        countdownTimerRef.current = null;
      }
      return;
    }
    
    countdownTimerRef.current = setInterval(() => {
      setLockSecondsLeft((s) => {
        if (s <= 1) {
          setIsRateLocked(false);
          setLockedData(null);
          setShowPreview(false);
          toast({ 
            title: '汇率锁定已失效', 
            description: '请重新锁定汇率', 
            variant: 'destructive' 
          });
          return 12;
        }
        return s - 1;
      });
    }, 1000);
    
    return () => {
      if (countdownTimerRef.current) {
        clearInterval(countdownTimerRef.current);
        countdownTimerRef.current = null;
      }
    };
  }, [isRateLocked, toast]);

  // 切换付款方式或修改金额时重置倒计时
  useEffect(() => {
    if (isRateLocked) {
      // 停止倒计时
      if (countdownTimerRef.current) {
        clearInterval(countdownTimerRef.current);
        countdownTimerRef.current = null;
      }
      setIsRateLocked(false);
      setLockedData(null);
      setLockSecondsLeft(12);
      setShowPreview(false);
    }
  }, [selectedMethod, payCny, sellUsdt, side]); // eslint-disable-line react-hooks/exhaustive-deps

  const createOrderMutation = useMutation({
    mutationFn: async () => {
      // 由后台根据金额、方向和支付方式自动撮合承兑商，此处不要求用户选具体承兑商
      const listing = lockedData?.listing || displayListing;
      if (!listing) throw new Error('当前条件下暂无可撮合的订单，请调整金额或支付方式稍后重试');
      
      const orderUsdt = lockedData?.usdt || usdt;
      const orderCny = lockedData?.cny || cny;
      
      if (!orderUsdt || orderUsdt <= 0) throw new Error(side === 'buy' ? '请输入金额' : '请输入数量');

      const minCny = Number(listing.min_amount || listing.minAmount || 0);
      const maxCny = Number(listing.max_amount || listing.maxAmount || 0);
      if (minCny && orderCny < minCny) throw new Error(`金额不能低于 ${minCny} CNY`);
      if (maxCny && orderCny > maxCny) throw new Error(`金额不能高于 ${maxCny} CNY`);

      const available = Number(listing.available_amount || listing.availableAmount || 0);
      if (available && orderUsdt > available) throw new Error('当前队列可用数量不足，请减少数量或稍后重试');

      // 创建订单时只提交方向、金额和支付方式，由后端在承兑商委托池中自动撮合
      const res = await createOrder({
        order_type: orderType,
        pay_type: currentMethod, // 支付/收款方式
        usdt_amount: orderUsdt.toFixed(6),
        cny_amount: orderCny.toFixed(2),
      });
      return res.data;
    },
    onSuccess: (order: any) => {
      toast({ title: '订单已创建', description: '正在跳转订单详情...' });
      setShowPreview(false);
      setIsRateLocked(false);
      setLockedData(null);
      const orderId = order?.order_id || order?.id || order?.data?.order_id;
      router.push(`/order/${orderId}`);
    },
    onError: (e) => {
      toast({ title: '创建失败', description: e instanceof Error ? e.message : '请稍后重试', variant: 'destructive' });
    },
  });

  const handleLockRate = () => {
    if (!displayListing || !currentMethodData || !currentMethodData.hasListing) {
      toast({ title: '当前条件下暂无可撮合的订单', description: '请调整金额或支付方式，系统会自动匹配合适承兑商', variant: 'destructive' });
      return;
    }
    
    // 锁定当前汇率、承兑商、付款方式、订单金额
    setLockedData({
      rate: displayPrice,
      listing: displayListing,
      method: currentMethod,
      cny,
      usdt,
      methodData: currentMethodData,
    });
    setIsRateLocked(true);
    setLockSecondsLeft(12);
    setShowPreview(true);
  };

  const handleConfirmOrder = () => {
    if (!lockedData) {
      toast({ title: '汇率锁定已失效', description: '请重新预览', variant: 'destructive' });
      setIsRateLocked(false);
      setShowPreview(false);
      return;
    }
    // 使用锁定数据创建订单
    createOrderMutation.mutate();
  };

  // 切换展开/收起
  const toggleExpand = (method: PaymentMethod, e: React.MouseEvent) => {
    e.stopPropagation(); // 阻止触发选择
    setExpandedMethods((prev) => {
      const next = new Set(prev);
      if (next.has(method)) {
        next.delete(method);
      } else {
        next.add(method);
      }
      return next;
    });
  };

  // 切换付款方式时，自动收起上一个方式的详情
  useEffect(() => {
    if (selectedMethod) {
      setExpandedMethods((prev) => {
        const next = new Set(prev);
        // 收起其他方式
        ['alipay', 'bank', 'wechat'].forEach((m) => {
          if (m !== selectedMethod) {
            next.delete(m as PaymentMethod);
          }
        });
        return next;
      });
    }
  }, [selectedMethod]);

  return (
    <div className="w-full h-full p-4 md:p-6 bg-[#0B0E11] min-h-screen flex flex-col items-center justify-center">
      <div className="flex flex-col items-center gap-4 text-center">
        <Construction className="h-16 w-16 text-gray-500" />
        <h1 className="text-2xl font-semibold text-white">C2C 交易暂未开通</h1>
        <p className="text-gray-400 text-sm max-w-xs">该功能正在建设中，敬请期待。请先完成实名认证。</p>
        <Button
          variant="outline"
          className="mt-4 border-gray-700 text-gray-300 hover:bg-gray-800"
          onClick={() => router.push('/kyc')}
        >
          前往实名认证
        </Button>
      </div>
    </div>
  );
}

