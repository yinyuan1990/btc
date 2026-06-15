'use client';

import { useState } from 'react';
import { useRouter, useParams } from 'next/navigation';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Skeleton } from '@/components/ui/skeleton';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useToast } from '@/components/ui/use-toast';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { useOrder, useConfirmPayment, useReleaseUsdt, useCancelOrder, useApplyArbitration, useDisputeNotPaid } from '@/hooks';
import { useCountdown } from '@/hooks/use-countdown';
import { formatAmount, formatUsdt, copyToClipboard, getPaymentMethodText } from '@/lib/utils';
import { ArrowLeft, Clock, AlertCircle, CheckCircle, XCircle, Copy, MessageSquare, ChevronDown, ChevronUp, Upload, ImageIcon, X, RefreshCw } from 'lucide-react';
import { ChatWindow } from '@/components/chat/chat-window';
import { useQuery } from '@tanstack/react-query';
import api, { getToken } from '@/lib/api';

const STATUS_STYLES: Record<number, { color: string; bgColor: string; borderColor: string }> = {
  0: { color: 'text-yellow-700', bgColor: 'bg-yellow-50', borderColor: 'border-yellow-200' },
  1: { color: 'text-orange-700', bgColor: 'bg-orange-50', borderColor: 'border-orange-200' },
  2: { color: 'text-blue-700', bgColor: 'bg-blue-50', borderColor: 'border-blue-200' },
  3: { color: 'text-green-700', bgColor: 'bg-green-50', borderColor: 'border-green-200' },
  4: { color: 'text-gray-600', bgColor: 'bg-gray-50', borderColor: 'border-gray-200' },
  5: { color: 'text-red-700', bgColor: 'bg-red-50', borderColor: 'border-red-200' },
};

function getStatusInfo(status: number, isMerchant: boolean, isCnyPayer: boolean) {
  const style = STATUS_STYLES[status] || STATUS_STYLES[0];
  switch (status) {
    case 0:
      return { ...style, label: '待匹配', desc: '订单等待系统匹配中' };
    case 1:
      if (isMerchant) {
        return isCnyPayer
          ? { ...style, label: '待付款', desc: '请在限定时间内向对方付款' }
          : { ...style, label: '等待买家付款', desc: '等待对方付款，请注意查收' };
      }
      return isCnyPayer
        ? { ...style, label: '待付款', desc: '请在限定时间内完成付款' }
        : { ...style, label: '等待付款', desc: '等待买家完成付款' };
    case 2:
      if (isMerchant) {
        return isCnyPayer
          ? { ...style, label: '已付款，待放币', desc: '您已付款，等待对方确认释放USDT' }
          : { ...style, label: '待确认收款', desc: '对方已付款，请核实到账后释放USDT' };
      }
      return isCnyPayer
        ? { ...style, label: '已付款', desc: '已付款，等待承兑商确认释放USDT' }
        : { ...style, label: '待放币', desc: '买家已付款，等待承兑商释放USDT' };
    case 3:
      return { ...style, label: '已完成', desc: '交易已完成' };
    case 4:
      return { ...style, label: '已取消', desc: '订单已取消' };
    case 5:
      return { ...style, label: '仲裁中', desc: '订单进入仲裁，客服处理中' };
    default:
      return { ...style, label: '未知', desc: '' };
  }
}

export default function OrderDetailPage() {
  const router = useRouter();
  const params = useParams();
  const { toast } = useToast();
  const orderId = Number(params.id);

  const { data: order, isLoading, isFetching, refetch } = useOrder(orderId);
  const confirmPayment = useConfirmPayment();
  const releaseUsdt = useReleaseUsdt();
  const cancelOrder = useCancelOrder();
  const applyArbitration = useApplyArbitration();
  const disputeNotPaid = useDisputeNotPaid();

  const [showCancelDialog, setShowCancelDialog] = useState(false);
  const [showArbitrationDialog, setShowArbitrationDialog] = useState(false);
  const [arbitrationReason, setArbitrationReason] = useState('');
  const [showChat, setShowChat] = useState(false);
  const [expandedPaymentMethods, setExpandedPaymentMethods] = useState(false);
  const [showDisputeDialog, setShowDisputeDialog] = useState(false);
  const [disputeReason, setDisputeReason] = useState('');
  const [showReleaseDialog, setShowReleaseDialog] = useState(false);
  const [releasePayPassword, setReleasePayPassword] = useState('');
  const [paymentProofUrl, setPaymentProofUrl] = useState('');
  const [uploadingProof, setUploadingProof] = useState(false);
  const [showProofPreview, setShowProofPreview] = useState(false);

  // 判断当前用户角色：后端返回 isMerchant 标识
  const isMerchant = order?.isMerchant === true;
  // 外汇卖U订单: 承兑商是买方（付CNY），应视为付款方
  const isForexSell = order?.source === 'forex' && order?.orderType === 2;
  // 谁是付CNY方：
  // - 外汇卖U → 承兑商付CNY
  // - C2C买U(TYPE_BUY=1) → 会员付CNY
  // - C2C卖U(TYPE_SELL=2) → 承兑商付CNY
  const isCnyPayer = isForexSell
    ? isMerchant
    : (order?.orderType === 1 ? !isMerchant : isMerchant);
  const isBuyer = !isMerchant;
  // 谁能取消：付CNY方可取消（卖U方不能取消）
  const canCancel = isCnyPayer && (order?.status === 1);

  // 倒计时
  const timeLeft = useCountdown({ 
    targetTime: order?.timeoutAt || new Date().toISOString() 
  });

  const merchantIdForPayment = order?.merchant?.id || order?.merchantId;

  // 获取承兑商收款方式（买入时显示）
  const { data: paymentMethodsData } = useQuery({
    queryKey: ['merchant-payment-methods', merchantIdForPayment],
    queryFn: async () => {
      if (!merchantIdForPayment) return null;
      const res: any = await api.get(`/escrow/merchant/${merchantIdForPayment}/payment-methods`);
      return res.data || res;
    },
    enabled: !!order && isBuyer && (order.status === 1 || order.status === 2) && !!merchantIdForPayment,
  });

  const paymentMethods = paymentMethodsData || [];

  const handleCopy = async (text: string) => {
    const ok = await copyToClipboard(text);
    toast({
      title: ok ? '复制成功' : '复制失败',
      description: ok ? '已复制到剪贴板' : '请手动长按选择复制',
    });
  };

  const handleUploadProof = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      toast({ title: '图片不能超过5MB', variant: 'destructive' });
      return;
    }
    setUploadingProof(true);
    try {
      const formData = new FormData();
      formData.append('image', file);
      formData.append('type', 'payment');
      const token = getToken();
      const response = await fetch('/api/escrow/upload/image', {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${token}` },
        body: formData,
      });
      const data = await response.json();
      if (data.code !== 0) throw new Error(data.message || '上传失败');
      setPaymentProofUrl(data.data.url);
      toast({ title: '凭证上传成功' });
    } catch (error) {
      toast({
        title: '上传失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    } finally {
      setUploadingProof(false);
    }
  };

  const handleConfirmPayment = async () => {
    try {
      await confirmPayment.mutateAsync({ orderId, paymentProof: paymentProofUrl || undefined });
      toast({
        title: '操作成功',
        description: '已确认付款，等待承兑商释放USDT',
      });
    } catch (error) {
      toast({
        title: '操作失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  const handleRelease = async () => {
    if (!releasePayPassword || releasePayPassword.length !== 6) {
      toast({ title: '请输入6位支付密码', variant: 'destructive' });
      return;
    }
    try {
      await releaseUsdt.mutateAsync({ orderId, payPassword: releasePayPassword });
      toast({
        title: '操作成功',
        description: 'USDT已释放',
      });
      setShowReleaseDialog(false);
      setReleasePayPassword('');
    } catch (error) {
      toast({
        title: '操作失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  const handleDisputeNotPaid = async () => {
    try {
      await disputeNotPaid.mutateAsync({
        orderId,
        reason: disputeReason || '承兑商申诉：未收到付款，未收到资金',
      });
      toast({
        title: '申诉已提交',
        description: '客服将尽快处理您的申诉',
      });
      setShowDisputeDialog(false);
      setDisputeReason('');
    } catch (error) {
      toast({
        title: '申诉失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  const handleCancel = async () => {
    try {
      await cancelOrder.mutateAsync(orderId);
      toast({
        title: '订单已取消',
      });
      setShowCancelDialog(false);
    } catch (error: any) {
      const msg = error?.message || '请稍后重试';
      const isForbidden = msg.includes('无权') || msg.includes('承兑商');
      toast({
        title: isForbidden ? '无法取消订单' : '取消失败',
        description: msg,
        variant: 'destructive',
      });
      setShowCancelDialog(false);
    }
  };

  const handleArbitration = async () => {
    if (!arbitrationReason.trim()) {
      toast({
        title: '请输入仲裁原因',
        variant: 'destructive',
      });
      return;
    }

    try {
      await applyArbitration.mutateAsync({
        orderId,
        reason: arbitrationReason,
      });
      toast({
        title: '仲裁申请已提交',
        description: '客服将尽快处理',
      });
      setShowArbitrationDialog(false);
    } catch (error) {
      toast({
        title: '申请失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  if (isLoading) {
    return (
      <div className="container mx-auto px-4 py-6 max-w-4xl">
        <Skeleton className="h-8 w-32 mb-6" />
        <Card className="p-6">
          <div className="space-y-4">
            <Skeleton className="h-20 w-full" />
            <Skeleton className="h-32 w-full" />
            <Skeleton className="h-12 w-full" />
          </div>
        </Card>
      </div>
    );
  }

  if (!order) {
    return (
      <div className="container mx-auto px-4 py-6 max-w-4xl">
        <Alert variant="destructive">
          <AlertCircle className="h-4 w-4" />
          <AlertDescription>订单不存在</AlertDescription>
        </Alert>
        <Button onClick={() => router.back()} className="mt-4">
          返回
        </Button>
      </div>
    );
  }

  const statusInfo = getStatusInfo(order.status, isMerchant, isCnyPayer);

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl">
      {/* 返回 + 刷新 */}
      <div className="flex items-center justify-between mb-4">
        <Button variant="ghost" onClick={() => router.back()}>
          <ArrowLeft className="h-4 w-4 mr-2" />
          返回
        </Button>
        <Button variant="outline" size="sm" onClick={() => refetch()} disabled={isFetching}>
          <RefreshCw className={`h-4 w-4 mr-1 ${isFetching ? 'animate-spin' : ''}`} />
          刷新
        </Button>
      </div>

      {/* 订单状态 - 醒目大号 */}
      <Card className={`p-6 mb-4 border-2 ${statusInfo.borderColor} ${statusInfo.bgColor}`}>
        <div className="flex items-center justify-between mb-3">
          <div className="flex items-center gap-3">
            {order.status === 1 && <Clock className={`h-8 w-8 ${statusInfo.color}`} />}
            {order.status === 2 && <AlertCircle className={`h-8 w-8 ${statusInfo.color}`} />}
            {order.status === 3 && <CheckCircle className={`h-8 w-8 ${statusInfo.color}`} />}
            {order.status === 4 && <XCircle className={`h-8 w-8 ${statusInfo.color}`} />}
            {order.status === 5 && <AlertCircle className={`h-8 w-8 ${statusInfo.color}`} />}
            {order.status === 0 && <Clock className={`h-8 w-8 ${statusInfo.color}`} />}
            <div>
              <span className={`text-2xl font-bold ${statusInfo.color}`}>{statusInfo.label}</span>
              {statusInfo.desc && (
                <p className={`text-sm mt-0.5 ${statusInfo.color} opacity-80`}>{statusInfo.desc}</p>
              )}
            </div>
          </div>
        </div>
        <div className={`mt-3 p-3 rounded-lg border ${statusInfo.borderColor} bg-white/60`}>
          <div className={`text-sm ${statusInfo.color} opacity-70 mb-1`}>订单号</div>
          <div className="flex items-center gap-2">
            <span className={`font-mono text-base font-bold ${statusInfo.color}`}>{order.orderNo}</span>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => handleCopy(order.orderNo)}
            >
              <Copy className="h-4 w-4" />
            </Button>
          </div>
        </div>

        {/* 倒计时 - 待付款阶段 */}
        {order.status === 1 && timeLeft.seconds > 0 && (
          <div className="mt-4 p-4 rounded-xl border-2 border-red-400 bg-red-50 flex items-center gap-4">
            <div className="flex-shrink-0 w-12 h-12 rounded-full bg-red-100 flex items-center justify-center">
              <Clock className="h-6 w-6 text-red-600 animate-pulse" />
            </div>
            <div>
              <div className="text-sm text-red-600 font-medium mb-1">
                {isMerchant
                  ? (isCnyPayer ? '请在规定时间内向对方付款' : '等待对方付款，请注意查收')
                  : (isCnyPayer ? '请在规定时间内完成付款' : '等待买家完成付款')}
              </div>
              <div className="text-3xl font-bold text-red-600 font-mono tracking-wider">{timeLeft.formatted}</div>
              <div className="text-xs text-red-400 mt-1">超时未付款订单将自动取消</div>
            </div>
          </div>
        )}

        {/* 倒计时 - 已付款/待放币阶段 */}
        {order.status === 2 && timeLeft.seconds > 0 && (
          <div className="mt-4 p-4 rounded-xl border-2 border-orange-400 bg-orange-50 flex items-center gap-4">
            <div className="flex-shrink-0 w-12 h-12 rounded-full bg-orange-100 flex items-center justify-center">
              <Clock className="h-6 w-6 text-orange-600 animate-pulse" />
            </div>
            <div>
              <div className="text-sm text-orange-600 font-medium mb-1">
                {isMerchant
                  ? (isCnyPayer ? '您已付款，等待对方确认释放USDT' : '对方已付款，请尽快核实收款并放币')
                  : (isCnyPayer ? '已付款，等待承兑商确认放币' : '等待承兑商确认放币')}
              </div>
              <div className="text-3xl font-bold text-orange-600 font-mono tracking-wider">{timeLeft.formatted}</div>
              <div className="text-xs text-orange-400 mt-1">超时未放币将自动转入仲裁</div>
            </div>
          </div>
        )}
      </Card>

      {/* 交易信息 */}
      <Card className="p-6 mb-4">
        <h3 className="font-semibold mb-4">交易信息</h3>
        <div className="grid grid-cols-2 gap-4">
          <div>
            <div className="text-sm text-gray-500 mb-1">我的操作</div>
            <div className="font-medium text-lg">
              {(() => {
                const myBuy = isMerchant ? order.orderType !== 1 : order.orderType === 1;
                return (
                  <span className={myBuy ? 'text-blue-600 font-bold' : 'text-green-600 font-bold'}>
                    {myBuy ? '买入 USDT' : '卖出 USDT'}
                  </span>
                );
              })()}
            </div>
            <div className="text-xs text-gray-400 mt-0.5">
              {isMerchant ? (order.source === 'forex' ? '对方：商户' : '对方：会员') : `对方：${order.merchant?.user?.username || '承兑商'}`}
            </div>
          </div>
          <div>
            <div className="text-sm text-gray-500 mb-1">USDT 数量</div>
            <div className="text-xl font-bold text-blue-600">
              {isMerchant && order.source === 'forex' && order.merchantUsdtAmount
                ? formatUsdt(order.merchantUsdtAmount)
                : formatUsdt(order.usdtAmount)} USDT
            </div>
          </div>
          <div>
            <div className="text-sm text-gray-500 mb-1">交易金额</div>
            <div className="text-xl font-bold">
              ¥{formatAmount(order.cnyAmount)}
            </div>
          </div>
          <div>
            <div className="text-sm text-gray-500 mb-1">汇率</div>
            <div className="font-medium">
              ¥{isMerchant && order.source === 'forex' && order.listingPrice
                ? formatAmount(order.listingPrice)
                : formatAmount(order.price)}
            </div>
          </div>
          <div>
            <div className="text-sm text-gray-500 mb-1">创建时间</div>
            <div className="text-sm">
              {new Date(order.createdAt).toLocaleString('zh-CN')}
            </div>
          </div>
        </div>

        {/* 手续费/实际到账（已完成，承兑商不显示） */}
        {order.status === 3 && !isMerchant && (order.fee > 0 || order.actualAmount > 0) && (
          <div className="mt-4 pt-4 border-t">
            <div className="grid grid-cols-2 gap-4">
              {order.fee > 0 && (
                <div>
                  <div className="text-sm text-gray-500 mb-1">手续费</div>
                  <div className="font-medium text-amber-600">{formatUsdt(order.fee)} USDT</div>
                </div>
              )}
              {order.actualAmount > 0 && (
                <div>
                  <div className="text-sm text-gray-500 mb-1">实际到账</div>
                  <div className="font-medium text-green-600">{formatUsdt(order.actualAmount)} USDT</div>
                </div>
              )}
            </div>
          </div>
        )}

        {/* 外汇订单信息 */}
        {order.source === 'forex' && order.forexOrderId && (
          <div className="mt-4 pt-4 border-t">
            <div className="text-sm text-gray-500 mb-1">商户订单号</div>
            <div className="flex items-center gap-2">
              <span className="font-mono text-sm">{order.forexOrderId}</span>
              <Badge variant="outline">商户订单</Badge>
            </div>
          </div>
        )}

        {/* 链上溯源 - TXID */}
        {order.status === 3 && order.chainTxHash && (
          <div className="mt-4 pt-4 border-t">
            <div className="text-sm text-gray-500 mb-2">链上交易哈希（TXID）</div>
            <div className="flex items-center gap-2 bg-gray-100 p-3 rounded-lg border border-gray-200">
              <code className="flex-1 text-xs font-mono break-all text-gray-800">
                {order.chainTxHash}
              </code>
              <Button
                variant="ghost"
                size="sm"
                onClick={() => handleCopy(order.chainTxHash!)}
              >
                <Copy className="h-4 w-4" />
              </Button>
            </div>
            <a
              href={`https://tronscan.org/#/transaction/${order.chainTxHash}`}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center gap-2 mt-2 text-sm text-blue-600 hover:text-blue-800"
            >
              在 TronScan 查看链上记录
              <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
              </svg>
            </a>
          </div>
        )}
      </Card>

      {/* 支付方式标签 */}
      {order.payType && (
        <Card className="p-6 mb-4">
          <div className="flex items-center gap-3">
            <span className="text-sm text-gray-500">本单支付方式</span>
            <Badge variant="outline" className="text-sm">
              {order.payType === 'bank' && '银行卡'}
              {order.payType === 'alipay' && '支付宝'}
              {order.payType === 'wechat' && '微信'}
              {!['bank', 'alipay', 'wechat'].includes(order.payType) && order.payType}
            </Badge>
          </div>
        </Card>
      )}

      {/* 付款人/收款人真实姓名 */}
      {(order.payerRealName || order.receiverRealName) && (
        <Card className="p-6 mb-4">
          <h3 className="font-semibold mb-3">交易方信息</h3>
          <div className="space-y-3">
            {order.payerRealName && (
              <div className="flex justify-between items-center">
                <span className="text-sm text-gray-500">付款人</span>
                <span className="font-medium text-base">{order.payerRealName}</span>
              </div>
            )}
            {order.receiverRealName && (
              <div className="flex justify-between items-center">
                <span className="text-sm text-gray-500">收款人</span>
                <span className="font-medium text-base">{order.receiverRealName}</span>
              </div>
            )}
          </div>
        </Card>
      )}

      {/* 付款凭证展示 */}
      {order.paymentProof && order.status >= 2 && (
        <Card className="p-6 mb-4">
          <h3 className="font-semibold mb-3 flex items-center gap-2">
            <ImageIcon className="h-4 w-4" />
            付款凭证
          </h3>
          <img
            src={order.paymentProof}
            alt="付款凭证"
            className="max-w-[200px] rounded-lg border cursor-pointer hover:opacity-80 transition-opacity"
            onClick={() => setShowProofPreview(true)}
          />
        </Card>
      )}

      {/* 外汇卖U: 承兑商看到会员收款信息 */}
      {isForexSell && isMerchant && order.sellerPayment && (order.status === 1 || order.status === 2) && (
        <Card className="p-6 mb-4">
          <h3 className="font-semibold mb-4">会员收款信息（请向以下账户付款）</h3>
          <Alert className="mb-4">
            <AlertCircle className="h-4 w-4" />
            <AlertDescription>
              请按以下信息向会员转账 <strong className="text-red-600">¥{formatAmount(order.cnyAmount)}</strong>，转账后点击"我已付款"
            </AlertDescription>
          </Alert>
          <div className="border rounded-lg p-4 space-y-3">
            <div className="flex items-center gap-2 mb-2">
              <Badge variant="outline">
                {order.sellerPayment.payType === 'bank' && '银行卡'}
                {order.sellerPayment.payType === 'alipay' && '支付宝'}
                {order.sellerPayment.payType === 'wechat' && '微信'}
              </Badge>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-sm text-gray-500">收款人</span>
              <div className="flex items-center gap-2">
                <span className="font-medium">{order.sellerPayment.name}</span>
                <Button variant="ghost" size="sm" onClick={() => handleCopy(order.sellerPayment.name)}>
                  <Copy className="h-3 w-3" />
                </Button>
              </div>
            </div>
            <div className="flex justify-between items-center">
              <span className="text-sm text-gray-500">收款账号</span>
              <div className="flex items-center gap-2">
                <span className="font-mono font-medium">{order.sellerPayment.account}</span>
                <Button variant="ghost" size="sm" onClick={() => handleCopy(order.sellerPayment.account)}>
                  <Copy className="h-3 w-3" />
                </Button>
              </div>
            </div>
            {order.sellerPayment.payType === 'bank' && order.sellerPayment.bank && (
              <div className="flex justify-between items-center">
                <span className="text-sm text-gray-500">开户行</span>
                <div className="flex items-center gap-2">
                  <span>{order.sellerPayment.bank}</span>
                  <Button variant="ghost" size="sm" onClick={() => handleCopy(order.sellerPayment.bank)}>
                    <Copy className="h-3 w-3" />
                  </Button>
                </div>
              </div>
            )}
            {order.sellerPayment.qrCode && (
              <div className="mt-3 flex justify-center">
                <img src={order.sellerPayment.qrCode} alt="收款二维码" className="w-40 h-40 border rounded" />
              </div>
            )}
          </div>
        </Card>
      )}

      {/* 承兑商看买U订单: 显示自己的收款方式（买家要付款给承兑商） */}
      {isMerchant && !isForexSell && order.orderType === 1 && (order.status === 1 || order.status === 2) && order.merchantPaymentMethods && (
        <Card className="p-6 mb-4">
          <h3 className="font-semibold mb-4">我的收款方式（买家将付款到以下账户）</h3>
          <div className="space-y-3">
            {order.merchantPaymentMethods.filter((m: any) => !order.payType || m.type === order.payType).length > 0 ? (
              order.merchantPaymentMethods.filter((m: any) => !order.payType || m.type === order.payType).map((method: any, idx: number) => (
                <PaymentMethodCard key={idx} method={method} onCopy={handleCopy} />
              ))
            ) : (
              <Alert>
                <AlertCircle className="h-4 w-4" />
                <AlertDescription>
                  您尚未配置收款方式，请前往「收款方式」页面添加
                </AlertDescription>
              </Alert>
            )}
          </div>
        </Card>
      )}

      {/* 承兑商看C2C卖U订单: 显示会员的收款方式（承兑商要付款给会员） */}
      {isMerchant && !isForexSell && order.orderType === 2 && (order.status === 1 || order.status === 2) && order.memberPaymentMethods && (
        <Card className="p-6 mb-4">
          <h3 className="font-semibold mb-4">会员收款信息（请向以下账户付款）</h3>
          <Alert className="mb-4">
            <AlertCircle className="h-4 w-4" />
            <AlertDescription>
              请按以下收款方式向会员付款 <strong className="text-red-600">¥{formatAmount(order.cnyAmount)}</strong>
            </AlertDescription>
          </Alert>
          <div className="space-y-3">
            {order.memberPaymentMethods.filter((m: any) => !order.payType || m.type === order.payType).length > 0 ? (
              order.memberPaymentMethods.filter((m: any) => !order.payType || m.type === order.payType).map((method: any, idx: number) => (
                <PaymentMethodCard key={idx} method={method} onCopy={handleCopy} />
              ))
            ) : (
              <Alert>
                <AlertDescription>
                  会员尚未配置收款方式
                </AlertDescription>
              </Alert>
            )}
          </div>
        </Card>
      )}

      {/* 收款信息（买家视角，已锁定/已付款时显示） */}
      {isBuyer && !isMerchant && !isForexSell && (order.status === 1 || order.status === 2) && (
        <Card className="p-6 mb-4">
          <div className="flex items-center justify-between mb-4">
            <h3 className="font-semibold">承兑商收款信息</h3>
            <Button
              variant="ghost"
              size="sm"
              onClick={() => setExpandedPaymentMethods(!expandedPaymentMethods)}
            >
              {expandedPaymentMethods ? (
                <>
                  收起 <ChevronUp className="h-4 w-4 ml-1" />
                </>
              ) : (
                <>
                  展开查看 <ChevronDown className="h-4 w-4 ml-1" />
                </>
              )}
            </Button>
          </div>

          <Alert className="mb-4">
            <AlertCircle className="h-4 w-4" />
            <AlertDescription>
              请按以下收款方式向承兑商 <strong>{order.merchant?.user?.username}</strong> 付款
            </AlertDescription>
          </Alert>

          {expandedPaymentMethods && (
            <div className="space-y-3">
              {paymentMethods.filter((m: any) => !order.payType || m.type === order.payType).length > 0 ? (
                paymentMethods.filter((m: any) => !order.payType || m.type === order.payType).map((method: any) => (
                  <PaymentMethodCard key={method.id} method={method} onCopy={handleCopy} />
                ))
              ) : (
                <Alert>
                  <AlertDescription>
                    暂无收款方式，请联系承兑商
                  </AlertDescription>
                </Alert>
              )}
            </div>
          )}
        </Card>
      )}

      {/* 操作按钮 */}
      {(order.status === 1 || order.status === 2) && (
        <Card className="p-6 mb-4">
          <div className="flex flex-col gap-3">
            {/* CNY付款方：已锁定 → 上传凭证 + 确认付款 */}
            {isCnyPayer && order.status === 1 && (
              <>
                <div className="border-2 border-dashed border-gray-300 rounded-lg p-4">
                  <div className="text-sm font-medium text-gray-700 mb-2">付款凭证（选填）</div>
                  {paymentProofUrl ? (
                    <div className="relative inline-block">
                      <img
                        src={paymentProofUrl}
                        alt="付款凭证"
                        className="w-32 h-32 object-cover rounded-lg border cursor-pointer"
                        onClick={() => setShowProofPreview(true)}
                      />
                      <button
                        onClick={() => setPaymentProofUrl('')}
                        className="absolute -top-2 -right-2 bg-red-500 text-white rounded-full w-6 h-6 flex items-center justify-center text-xs hover:bg-red-600"
                      >
                        <X className="h-3 w-3" />
                      </button>
                      <div className="text-xs text-green-600 mt-1 flex items-center gap-1">
                        <CheckCircle className="h-3 w-3" /> 已上传
                      </div>
                    </div>
                  ) : (
                    <label className="flex flex-col items-center justify-center w-32 h-32 border-2 border-dashed border-blue-300 rounded-lg cursor-pointer hover:bg-blue-50 transition-colors">
                      <input
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={handleUploadProof}
                        disabled={uploadingProof}
                      />
                      {uploadingProof ? (
                        <div className="text-sm text-gray-500">上传中...</div>
                      ) : (
                        <>
                          <Upload className="h-8 w-8 text-blue-400 mb-1" />
                          <span className="text-xs text-blue-500">点击上传</span>
                        </>
                      )}
                    </label>
                  )}
                  <p className="text-xs text-gray-400 mt-2">支持 jpg/png/gif，不超过5MB</p>
                </div>
                <div className="flex gap-3">
                  <Button
                    className="flex-1"
                    size="lg"
                    onClick={handleConfirmPayment}
                    disabled={confirmPayment.isPending}
                  >
                    <CheckCircle className="h-5 w-5 mr-2" />
                    我已付款
                  </Button>
                  {canCancel && (
                    <Button
                      variant="outline"
                      size="lg"
                      onClick={() => setShowCancelDialog(true)}
                      disabled={cancelOrder.isPending}
                    >
                      取消订单
                    </Button>
                  )}
                </div>
              </>
            )}

            {/* 承兑商：已付款 → 释放USDT */}
            {isMerchant && !isForexSell && order.status === 2 && (
              <>
                <Button
                  className="w-full"
                  size="lg"
                  onClick={() => setShowReleaseDialog(true)}
                  disabled={releaseUsdt.isPending}
                >
                  <CheckCircle className="h-5 w-5 mr-2" />
                  确认收款，释放 USDT
                </Button>
                <Button
                  variant="destructive"
                  className="w-full"
                  size="lg"
                  onClick={() => setShowDisputeDialog(true)}
                  disabled={disputeNotPaid.isPending}
                >
                  <AlertCircle className="h-5 w-5 mr-2" />
                  未收到付款
                </Button>
              </>
            )}

            {/* 承兑商：已锁定且买单 → 等待买家付款 */}
            {isMerchant && !isForexSell && order.status === 1 && (
              <Button
                className="w-full"
                size="lg"
                disabled
              >
                <Clock className="h-5 w-5 mr-2" />
                等待买家付款...
              </Button>
            )}

            {/* 会员（非付款方）等待中：已付款状态，灰色等待提示 */}
            {!isMerchant && order.status === 2 && (
              <Button className="w-full" size="lg" disabled>
                <Clock className="h-5 w-5 mr-2" />
                等待承兑商确认放币...
              </Button>
            )}

            {/* 仲裁按钮：仅已付款状态且非承兑商时显示 */}
            {order.status === 2 && !isMerchant && (
              <Button
                variant="outline"
                size="lg"
                className="w-full border-red-200 text-red-600 hover:bg-red-50 hover:text-red-700"
                onClick={() => setShowArbitrationDialog(true)}
              >
                <AlertCircle className="h-4 w-4 mr-2" />
                申请仲裁
              </Button>
            )}
          </div>
        </Card>
      )}

      {/* 聊天按钮（外汇平台订单不支持聊天） */}
      {order.source !== 'forex' && (
        <>
          <Button
            variant="outline"
            className="w-full"
            size="lg"
            onClick={() => setShowChat(!showChat)}
          >
            <MessageSquare className="h-4 w-4 mr-2" />
            {showChat ? '关闭聊天' : '打开聊天'}
          </Button>

          {showChat && (
            <Card className="mt-4 p-4">
              <ChatWindow
                orderId={orderId}
                isBuyer={isBuyer}
                orderStatus={order.status}
                timeoutAt={order.timeoutAt}
              />
            </Card>
          )}
        </>
      )}

      {/* 取消订单对话框 */}
      <Dialog open={showCancelDialog} onOpenChange={setShowCancelDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>确认取消订单？</DialogTitle>
            <DialogDescription>
              取消后订单将无法恢复，请确认是否继续
            </DialogDescription>
          </DialogHeader>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowCancelDialog(false)}>
              返回
            </Button>
            <Button variant="destructive" onClick={handleCancel}>
              确认取消
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* 仲裁对话框 */}
      <Dialog open={showArbitrationDialog} onOpenChange={setShowArbitrationDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>申请仲裁</DialogTitle>
            <DialogDescription>
              请详细描述您遇到的问题，客服将尽快处理
            </DialogDescription>
          </DialogHeader>
          <Textarea
            placeholder="请输入仲裁原因..."
            value={arbitrationReason}
            onChange={(e) => setArbitrationReason(e.target.value)}
            rows={5}
          />
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowArbitrationDialog(false)}>
              取消
            </Button>
            <Button onClick={handleArbitration}>
              提交申请
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* 申诉未收到付款对话框 */}
      <Dialog open={showDisputeDialog} onOpenChange={setShowDisputeDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>申诉未收到付款</DialogTitle>
            <DialogDescription>
              如果您未收到买家的付款，请提交申诉。客服将审核证据链后处理。
            </DialogDescription>
          </DialogHeader>
          <div className="space-y-4">
            <Textarea
              placeholder="请描述情况（可选）..."
              value={disputeReason}
              onChange={(e) => setDisputeReason(e.target.value)}
              rows={4}
            />
            <Alert>
              <AlertDescription>
                提交申诉后，订单将进入仲裁流程，客服将审核证据链后决定是否放行。
              </AlertDescription>
            </Alert>
          </div>
          <DialogFooter>
            <Button variant="outline" onClick={() => setShowDisputeDialog(false)}>
              取消
            </Button>
            <Button
              onClick={handleDisputeNotPaid}
              variant="destructive"
              disabled={disputeNotPaid.isPending}
            >
              {disputeNotPaid.isPending ? '提交中...' : '确认申诉'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* 释放USDT支付密码弹框 */}
      <Dialog open={showReleaseDialog} onOpenChange={(open) => { setShowReleaseDialog(open); if (!open) setReleasePayPassword(''); }}>
        <DialogContent className="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle className="text-xl">确认释放 USDT</DialogTitle>
          </DialogHeader>

          <div className="space-y-4">
            {/* 对账确认项 */}
            <div className="rounded-lg border-2 border-orange-200 bg-orange-50 p-4 space-y-3">
              <p className="font-bold text-orange-800 text-base">请逐项核实后再放币：</p>

              <div className="flex gap-2">
                <span className="text-orange-700 font-bold shrink-0">1.</span>
                <p className="text-sm text-orange-900">
                  <strong>付款人姓名</strong>：必须与平台订单姓名一致<br />
                  <span className="text-orange-600">（如不一致，请勿放币）</span>
                </p>
              </div>

              <div className="flex gap-2">
                <span className="text-orange-700 font-bold shrink-0">2.</span>
                <p className="text-sm text-orange-900">
                  订单金额 <strong className="text-lg text-red-600">¥{order ? formatAmount(order.cnyAmount) : '--'}</strong>，请打开对应收款APP，<strong>到账金额必须与订单金额一致</strong>
                </p>
              </div>

              <div className="flex gap-2">
                <span className="text-orange-700 font-bold shrink-0">3.</span>
                <p className="text-sm text-orange-900">
                  确认资金已<strong>实际到账</strong>（非短信/截图）
                </p>
              </div>
            </div>

            {/* 风险提示 */}
            <div className="rounded-lg border border-red-300 bg-red-50 p-3">
              <p className="text-sm font-bold text-red-700 mb-1">风险提示</p>
              <ul className="text-xs text-red-600 space-y-1 list-disc list-inside">
                <li>未到账放币造成损失需自行承担</li>
                <li>谨防伪造截图、延迟到账、撤回交易</li>
              </ul>
            </div>

            {/* 密码输入居中 */}
            <div className="flex flex-col items-center pt-2">
              <label className="text-sm font-medium text-muted-foreground mb-2">请输入6位支付密码</label>
              <input
                type="password"
                inputMode="numeric"
                maxLength={6}
                value={releasePayPassword}
                onChange={(e) => setReleasePayPassword(e.target.value.replace(/\D/g, ''))}
                onKeyDown={(e) => e.key === 'Enter' && releasePayPassword.length === 6 && handleRelease()}
                placeholder="······"
                className="h-12 w-48 rounded-lg border-2 border-input bg-background text-center text-2xl tracking-[0.5em] font-mono focus:border-primary focus:outline-none"
                autoFocus
              />
            </div>
          </div>

          <DialogFooter className="gap-2 sm:gap-0">
            <Button variant="outline" onClick={() => { setShowReleaseDialog(false); setReleasePayPassword(''); }}>
              取消
            </Button>
            <Button
              onClick={handleRelease}
              disabled={releaseUsdt.isPending || releasePayPassword.length !== 6}
            >
              {releaseUsdt.isPending ? '处理中...' : '确认释放'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* 付款凭证预览 */}
      <Dialog open={showProofPreview} onOpenChange={setShowProofPreview}>
        <DialogContent className="sm:max-w-2xl p-2">
          <img
            src={order?.paymentProof || paymentProofUrl}
            alt="付款凭证"
            className="w-full rounded-lg"
          />
        </DialogContent>
      </Dialog>
    </div>
  );
}

function PaymentMethodCard({ method, onCopy }: { method: any; onCopy: (text: string) => void }) {
  const isBank = method.type === 'bank';
  const isAlipay = method.type === 'alipay';
  const isWechat = method.type === 'wechat';

  return (
    <div className="border rounded-lg p-4">
      <div className="flex items-center gap-2 mb-3">
        <Badge variant="outline">
          {isBank && '银行卡'}
          {isAlipay && '支付宝'}
          {isWechat && '微信'}
        </Badge>
      </div>
      <div className="space-y-2 text-sm">
        <div className="flex justify-between items-center">
          <span className="text-gray-500">收款人：</span>
          <div className="flex items-center gap-2">
            <span className="font-medium">{method.accountName}</span>
            <Button variant="ghost" size="sm" onClick={() => onCopy(method.accountName)}>
              <Copy className="h-3 w-3" />
            </Button>
          </div>
        </div>

        {isBank && (
          <>
            <div className="flex justify-between items-center">
              <span className="text-gray-500">银行卡号：</span>
              <div className="flex items-center gap-2">
                <span className="font-mono font-medium">{method.accountNo}</span>
                <Button variant="ghost" size="sm" onClick={() => onCopy(method.accountNo)}>
                  <Copy className="h-3 w-3" />
                </Button>
              </div>
            </div>
            {method.bankName && (
              <div className="flex justify-between items-center">
                <span className="text-gray-500">开户银行：</span>
                <div className="flex items-center gap-2">
                  <span>{method.bankName}</span>
                  <Button variant="ghost" size="sm" onClick={() => onCopy(method.bankName)}>
                    <Copy className="h-3 w-3" />
                  </Button>
                </div>
              </div>
            )}
            {method.bankBranch && (
              <div className="flex justify-between items-center">
                <span className="text-gray-500">开户支行：</span>
                <div className="flex items-center gap-2">
                  <span className="text-xs">{method.bankBranch}</span>
                  <Button variant="ghost" size="sm" onClick={() => onCopy(method.bankBranch)}>
                    <Copy className="h-3 w-3" />
                  </Button>
                </div>
              </div>
            )}
          </>
        )}

        {(isAlipay || isWechat) && (
          <>
            <div className="flex justify-between items-center">
              <span className="text-gray-500">{isAlipay ? '支付宝账号' : '微信号'}：</span>
              <div className="flex items-center gap-2">
                <span className="font-mono font-medium">{method.accountNo}</span>
                <Button variant="ghost" size="sm" onClick={() => onCopy(method.accountNo)}>
                  <Copy className="h-3 w-3" />
                </Button>
              </div>
            </div>
            {method.qrCodeUrl && (
              <div className="mt-3 flex justify-center">
                <img src={method.qrCodeUrl} alt="收款二维码" className="w-40 h-40 border rounded" />
              </div>
            )}
          </>
        )}
      </div>
    </div>
  );
}
