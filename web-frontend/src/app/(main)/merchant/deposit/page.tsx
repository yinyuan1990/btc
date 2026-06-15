'use client';

import { useState, useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { useMerchantInfo } from '@/hooks/api/merchant';
import { applyDeposit, applyWithdraw, getMyDepositRecords, getMyWithdrawRecords } from '@/lib/api/deposit-audit';
import api from '@/lib/api';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Copy, CheckCircle2 } from 'lucide-react';
import { copyToClipboard, formatAmount } from '@/lib/utils';
import { Wallet, TrendingUp, Lock, ArrowUpCircle, ArrowDownCircle } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';

const tronAddressRegex = /^T[1-9A-HJ-NP-Za-km-z]{33}$/;

const depositSchema = z.object({
  amount: z.string()
    .min(1, '请输入金额')
    .refine((val) => !isNaN(Number(val)) && Number(val) > 0, '请输入有效的金额'),
  /**
   * 实际转出 USDT 的 TRON 地址（选填）。
   * 与申请时绑定钱包一致时可点默认带出；不填则仅按交易哈希链上核验。
   * 若填写，审核时须与链上转出地址完全一致（交易所提现多为平台热钱包，建议不填此项）。
   */
  from_address: z
    .string()
    .trim()
    .refine((s) => s === '' || tronAddressRegex.test(s), '付款地址格式不正确（需为 T 开头的 34 位 TRON 地址）'),
  tx_hash: z.string()
    .min(1, '请输入交易哈希')
    .min(10, '交易哈希格式不正确'),
});

const withdrawSchema = z.object({
  amount: z.string()
    .min(1, '请输入金额')
    .refine((val) => !isNaN(Number(val)) && Number(val) > 0, '请输入有效的金额'),
  toAddress: z.string().min(1, '请输入提现地址'),
  payPassword: z.string().length(6, '支付密码为6位数字').regex(/^\d+$/, '支付密码只能是数字'),
});

type DepositForm = z.infer<typeof depositSchema>;
type WithdrawForm = z.infer<typeof withdrawSchema>;

export default function MerchantDepositPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const { data: merchantInfo, isLoading } = useMerchantInfo();

  const depositApply = useDepositApplyMutation(queryClient, toast);
  const withdrawApply = useWithdrawApplyMutation(queryClient, toast);
  const [copied, setCopied] = useState(false);

  const { data: platformAddrData } = useQuery({
    queryKey: ['platform-address'],
    queryFn: () => api.get('/escrow/deposit/platform-address'),
  });
  const platformAddr =
    (platformAddrData as { data?: { address?: string } })?.data?.address?.trim() || '';

  const { data: requirementsData } = useQuery({
    queryKey: ['merchant-apply-requirements'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/apply/requirements');
      return (res as any)?.data || {};
    },
  });
  const minDeposit = (requirementsData as any)?.min_deposit || '1000';

  const copyAddress = async () => {
    if (!platformAddr) {
      toast({
        title: '暂无可复制地址',
        description: '请等待平台地址加载完成后再试',
        variant: 'destructive',
      });
      return;
    }
    const ok = await copyToClipboard(platformAddr);
    if (ok) {
      setCopied(true);
      setTimeout(() => setCopied(false), 2000);
    } else {
      toast({
        title: '复制失败',
        description: '浏览器不允许自动复制，请长按地址手动复制',
        variant: 'destructive',
      });
    }
  };

  const { data: depositRecords } = useQuery({
    queryKey: ['my-deposit-records'],
    queryFn: () => getMyDepositRecords({ page: 1, page_size: 20 }),
  });
  const { data: withdrawRecords } = useQuery({
    queryKey: ['my-withdraw-records'],
    queryFn: () => getMyWithdrawRecords({ page: 1, page_size: 20 }),
  });

  const [showDepositDialog, setShowDepositDialog] = useState(false);
  const [showWithdrawDialog, setShowWithdrawDialog] = useState(false);

  const {
    register: registerDeposit,
    handleSubmit: handleSubmitDeposit,
    reset: resetDeposit,
    setValue: setDepositField,
    formState: { errors: errorsDeposit },
  } = useForm<DepositForm>({
    resolver: zodResolver(depositSchema),
    defaultValues: { from_address: '' },
  });

  useEffect(() => {
    if (showDepositDialog && merchantInfo?.walletAddress) {
      setDepositField('from_address', merchantInfo.walletAddress);
    }
  }, [showDepositDialog, merchantInfo?.walletAddress, setDepositField]);

  const {
    register: registerWithdraw,
    handleSubmit: handleSubmitWithdraw,
    reset: resetWithdraw,
    formState: { errors: errorsWithdraw },
  } = useForm<WithdrawForm>({
    resolver: zodResolver(withdrawSchema),
  });

  const handleDeposit = async (data: DepositForm) => {
    if (!platformAddr) {
      toast({
        title: '请稍候',
        description: '平台收款地址加载中，请稍后再提交',
        variant: 'destructive',
      });
      return;
    }
    try {
      await depositApply.mutateAsync({
        amount: data.amount,
        tx_hash: data.tx_hash,
        to_address: platformAddr,
        ...(data.from_address.trim() ? { from_address: data.from_address.trim() } : {}),
        chain: 'TRC20',
      });
      toast({
        title: '缴纳成功',
        description: '充值申请已提交，等待审核',
      });
      setShowDepositDialog(false);
      resetDeposit();
    } catch (error) {
      toast({
        title: '缴纳失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  const handleWithdraw = async (data: WithdrawForm) => {
    try {
      await withdrawApply.mutateAsync({ amount: data.amount, toAddress: data.toAddress, payPassword: data.payPassword });
      toast({
        title: '退还成功',
        description: '提现申请已提交，等待审核',
      });
      setShowWithdrawDialog(false);
      resetWithdraw();
    } catch (error) {
      toast({
        title: '退还失败',
        description: error instanceof Error ? error.message : '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl">
      <h1 className="text-2xl font-bold mb-6">保证金管理</h1>

      {/* 保证金概览 */}
      <Card className="p-6 mb-6 bg-gradient-to-br from-purple-50 to-pink-50">
        {isLoading ? (
          <Skeleton className="h-32 w-full" />
        ) : (
          <>
            <div className="flex items-center gap-3 mb-6">
              <div className="h-12 w-12 rounded-full bg-purple-500 flex items-center justify-center">
                <Wallet className="h-6 w-6 text-white" />
              </div>
              <div>
                <div className="text-sm text-gray-600">保证金总额</div>
                <div className="text-2xl sm:text-3xl font-bold text-purple-600 break-all">
                  {formatAmount(merchantInfo?.depositAmount || '0')} USDT
                </div>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div className="p-3 bg-white rounded-lg shadow-sm border overflow-hidden">
                <div className="flex items-center gap-2 mb-2">
                  <div className="h-8 w-8 rounded-full bg-green-100 flex items-center justify-center shrink-0">
                    <TrendingUp className="h-4 w-4 text-green-600" />
                  </div>
                  <div className="text-xs font-medium text-gray-500">可用保证金</div>
                </div>
                <div className="text-base font-bold text-green-600 truncate">
                  {formatAmount(merchantInfo?.depositAvailable || '0')}
                  <span className="text-[10px] font-normal text-gray-400 ml-1">USDT</span>
                </div>
              </div>

              <div className="p-3 bg-white rounded-lg shadow-sm border overflow-hidden">
                <div className="flex items-center gap-2 mb-2">
                  <div className="h-8 w-8 rounded-full bg-yellow-100 flex items-center justify-center shrink-0">
                    <Lock className="h-4 w-4 text-yellow-600" />
                  </div>
                  <div className="text-xs font-medium text-gray-500">冻结保证金</div>
                </div>
                <div className="text-base font-bold text-yellow-600 truncate">
                  {formatAmount(merchantInfo?.depositFrozen || '0')}
                  <span className="text-[10px] font-normal text-gray-400 ml-1">USDT</span>
                </div>
              </div>
            </div>
          </>
        )}
      </Card>

      {/* 操作按钮 */}
      <div className="grid grid-cols-2 gap-4 mb-6">
        <Button
          size="lg"
          onClick={() => setShowDepositDialog(true)}
          className="h-20"
        >
          <ArrowUpCircle className="h-5 w-5 mr-2" />
          缴纳保证金
        </Button>
        <Button
          size="lg"
          variant="outline"
          onClick={() => setShowWithdrawDialog(true)}
          className="h-20"
        >
          <ArrowDownCircle className="h-5 w-5 mr-2" />
          退还保证金
        </Button>
      </div>

      {/* 充值记录 */}
      <Card className="p-6 mb-6">
        <h3 className="text-lg font-semibold mb-4 flex items-center gap-2">
          <ArrowUpCircle className="h-5 w-5 text-green-500" />
          充值记录
        </h3>
        {(depositRecords?.data?.data || []).length === 0 ? (
          <div className="text-center text-gray-400 py-8">暂无充值记录</div>
        ) : (
          <div className="space-y-3">
            {(depositRecords?.data?.data || []).slice(0, 10).map((r: any) => {
              const statusMap: Record<string, { text: string; bg: string; text_color: string }> = {
                pending:   { text: '待确认', bg: 'bg-yellow-50', text_color: 'text-yellow-700' },
                confirmed: { text: '已确认', bg: 'bg-green-50',  text_color: 'text-green-700' },
                failed:    { text: '失败',   bg: 'bg-red-50',    text_color: 'text-red-700' },
              };
              const s = statusMap[r.status] || { text: r.status, bg: 'bg-gray-50', text_color: 'text-gray-600' };
              return (
                <div key={r.id} className="flex items-center justify-between p-3 rounded-lg border hover:bg-gray-50/50 transition-colors">
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center gap-2 mb-1">
                      <span className="text-base font-semibold">+{formatAmount(r.amount)} USDT</span>
                      <span className={`text-xs px-2 py-0.5 rounded-full font-medium ${s.bg} ${s.text_color}`}>
                        {s.text}
                      </span>
                    </div>
                    <div className="text-xs text-gray-400 space-y-0.5">
                      {r.tx_hash && (
                        <div className="truncate max-w-[260px]" title={r.tx_hash}>
                          交易哈希: {r.tx_hash}
                        </div>
                      )}
                      <div>{r.created_at ? new Date(r.created_at).toLocaleString('zh-CN') : ''}</div>
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </Card>

      {/* 提现记录 */}
      <Card className="p-6 mb-6">
        <h3 className="text-lg font-semibold mb-4 flex items-center gap-2">
          <ArrowDownCircle className="h-5 w-5 text-orange-500" />
          提现记录
        </h3>
        {(withdrawRecords?.data?.data || []).length === 0 ? (
          <div className="text-center text-gray-400 py-8">暂无提现记录</div>
        ) : (
          <div className="space-y-3">
            {(withdrawRecords?.data?.data || []).slice(0, 10).map((r: any) => {
              const statusMap: Record<string, { text: string; bg: string; text_color: string }> = {
                pending:    { text: '待审核', bg: 'bg-yellow-50', text_color: 'text-yellow-700' },
                approved:   { text: '已通过', bg: 'bg-blue-50',   text_color: 'text-blue-700' },
                processing: { text: '处理中', bg: 'bg-blue-50',   text_color: 'text-blue-600' },
                completed:  { text: '已完成', bg: 'bg-green-50',  text_color: 'text-green-700' },
                rejected:   { text: '已拒绝', bg: 'bg-red-50',    text_color: 'text-red-700' },
              };
              const s = statusMap[r.status] || { text: r.status, bg: 'bg-gray-50', text_color: 'text-gray-600' };
              return (
                <div key={r.id} className="flex items-center justify-between p-3 rounded-lg border hover:bg-gray-50/50 transition-colors">
                  <div className="flex-1 min-w-0">
                    <div className="flex items-center gap-2 mb-1">
                      <span className="text-base font-semibold text-orange-600">-{formatAmount(r.amount)} USDT</span>
                      <span className={`text-xs px-2 py-0.5 rounded-full font-medium ${s.bg} ${s.text_color}`}>
                        {s.text}
                      </span>
                    </div>
                    <div className="text-xs text-gray-400 space-y-0.5">
                      {r.to_address && (
                        <div className="truncate max-w-[260px]" title={r.to_address}>
                          提现至: {r.to_address}
                        </div>
                      )}
                      {r.actual_amount && r.actual_amount !== r.amount && (
                        <div>实际到账: {formatAmount(r.actual_amount)} USDT</div>
                      )}
                      {r.reject_reason && (
                        <div className="text-red-500">原因: {r.reject_reason}</div>
                      )}
                      <div>{r.created_at ? new Date(r.created_at).toLocaleString('zh-CN') : ''}</div>
                    </div>
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </Card>

      {/* 说明信息 */}
      <Card className="p-6">
        <h3 className="font-semibold mb-4">保证金说明</h3>
        <div className="space-y-3 text-sm text-gray-600">
          <Alert>
            <AlertDescription>
              <p className="mb-2">💡 <strong>什么是保证金？</strong></p>
              <p>保证金是承兑商为保证交易安全而缴纳的资金，用于保障买家权益。</p>
            </AlertDescription>
          </Alert>

          <Alert>
            <AlertDescription>
              <p className="mb-2">📋 <strong>保证金规则</strong></p>
              <ul className="list-disc list-inside space-y-1">
                <li>最低保证金：{Number(minDeposit).toLocaleString()} USDT</li>
                <li>创建挂单时会冻结相应金额的保证金</li>
                <li>订单完成后保证金自动解冻</li>
                <li>可用保证金可随时退还</li>
              </ul>
            </AlertDescription>
          </Alert>

          <Alert>
            <AlertDescription>
              <p className="mb-2">⚠️ <strong>注意事项</strong></p>
              <ul className="list-disc list-inside space-y-1">
                <li>退还保证金前请确保没有进行中的订单</li>
                <li>保证金不足时无法创建新挂单</li>
                <li>恶意交易可能导致保证金被扣除</li>
              </ul>
            </AlertDescription>
          </Alert>
        </div>
      </Card>

      {/* 缴纳保证金对话框 */}
      <Dialog open={showDepositDialog} onOpenChange={setShowDepositDialog}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>缴纳保证金</DialogTitle>
            <DialogDescription>
              请先将 USDT (TRC20) 转账到平台地址，再提交交易哈希
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSubmitDeposit(handleDeposit)} className="space-y-4">
            {/* 平台收款地址 */}
            <div className="rounded-lg border bg-muted/50 p-3">
              <Label className="text-xs text-muted-foreground">平台收款地址 (TRC20)</Label>
              <div className="flex items-center gap-2 mt-1">
                <code className="flex-1 text-xs break-all bg-background rounded px-2 py-1.5 border select-all">
                  {platformAddr || '加载中...'}
                </code>
                <Button
                  type="button"
                  variant="outline"
                  size="sm"
                  onClick={() => void copyAddress()}
                  disabled={!platformAddr}
                  className="shrink-0"
                  title="复制地址"
                >
                  {copied ? <CheckCircle2 className="h-4 w-4 text-green-500" /> : <Copy className="h-4 w-4" />}
                </Button>
              </div>
            </div>

            <div>
              <Label htmlFor="fromAddress">付款钱包地址 (TRC20，选填)</Label>
              <Input
                id="fromAddress"
                type="text"
                autoComplete="off"
                placeholder="默认带出您申请时绑定的钱包，可自行修改"
                {...registerDeposit('from_address')}
                className="mt-1 font-mono text-xs"
              />
              {errorsDeposit.from_address && (
                <p className="text-sm text-red-600 mt-1">{errorsDeposit.from_address.message}</p>
              )}
              <p className="text-xs text-muted-foreground mt-1">
                与承兑商申请时「您的 TRON 钱包地址」一致时便于核对；从交易所提现转出方多为平台地址，请清空此项，仅填哈希即可。
              </p>
            </div>

            <div>
              <Label htmlFor="depositAmount">充值金额 (USDT)</Label>
              <Input
                id="depositAmount"
                type="text"
                inputMode="decimal"
                placeholder={`最低${minDeposit}`}
                {...registerDeposit('amount')}
                className="mt-1"
              />
              {errorsDeposit.amount && (
                <p className="text-sm text-red-600 mt-1">{errorsDeposit.amount.message}</p>
              )}
            </div>

            <div>
              <Label htmlFor="txHash">交易哈希 (TX Hash)</Label>
              <Input
                id="txHash"
                type="text"
                placeholder="转账成功后的交易哈希"
                {...registerDeposit('tx_hash')}
                className="mt-1 font-mono text-xs"
              />
              {errorsDeposit.tx_hash && (
                <p className="text-sm text-red-600 mt-1">{errorsDeposit.tx_hash.message}</p>
              )}
            </div>

            <Alert>
              <AlertDescription className="text-sm">
                <strong>操作步骤：</strong>
                <ol className="list-decimal list-inside mt-1 space-y-0.5">
                  <li>复制上方平台地址（提交时会一并传给后台，须与链上收款地址一致）</li>
                  <li>在钱包中向该地址转入 USDT (TRC20)</li>
                  <li>填写转账金额与交易哈希（后台将按哈希核对链上收款方与金额）</li>
                  <li>请勿使用非本页展示的地址，否则审核无法通过</li>
                </ol>
              </AlertDescription>
            </Alert>

            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => setShowDepositDialog(false)}
              >
                取消
              </Button>
              <Button type="submit" disabled={depositApply.isPending}>
                {depositApply.isPending ? '处理中...' : '提交申请'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* 退还保证金对话框 */}
      <Dialog open={showWithdrawDialog} onOpenChange={setShowWithdrawDialog}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>退还保证金</DialogTitle>
            <DialogDescription>
              请输入要退还的保证金金额（USDT）
            </DialogDescription>
          </DialogHeader>

          <form onSubmit={handleSubmitWithdraw(handleWithdraw)} className="space-y-4">
            <div>
              <Label htmlFor="withdrawAddress">提现地址</Label>
              <Input
                id="withdrawAddress"
                placeholder="T开头的34位TRON地址"
                {...registerWithdraw('toAddress')}
                className="mt-1"
              />
              {errorsWithdraw.toAddress && (
                <p className="text-sm text-red-600 mt-1">{errorsWithdraw.toAddress.message}</p>
              )}
            </div>
            <div>
              <Label htmlFor="withdrawAmount">金额 (USDT)</Label>
              <Input
                id="withdrawAmount"
                type="text"
                inputMode="decimal"
                placeholder={`最多 ${formatAmount(merchantInfo?.depositAvailable || '0')}`}
                {...registerWithdraw('amount')}
                className="mt-1"
              />
              {errorsWithdraw.amount && (
                <p className="text-sm text-red-600 mt-1">{errorsWithdraw.amount.message}</p>
              )}
              <p className="text-sm text-gray-500 mt-1">
                可用保证金: {formatAmount(merchantInfo?.depositAvailable || '0')} USDT
              </p>
            </div>

            <div>
              <Label htmlFor="payPassword">支付密码</Label>
              <Input
                id="payPassword"
                type="password"
                inputMode="numeric"
                maxLength={6}
                placeholder="请输入6位数字支付密码"
                {...registerWithdraw('payPassword')}
                className="mt-1"
              />
              {errorsWithdraw.payPassword && (
                <p className="text-sm text-red-600 mt-1">{errorsWithdraw.payPassword.message}</p>
              )}
            </div>

            <Alert>
              <AlertDescription className="text-sm">
                提交后将进入审核流程，审核通过后扣减保证金并执行转账
              </AlertDescription>
            </Alert>

            <DialogFooter>
              <Button
                type="button"
                variant="outline"
                onClick={() => setShowWithdrawDialog(false)}
              >
                取消
              </Button>
              <Button type="submit" disabled={withdrawApply.isPending}>
                {withdrawApply.isPending ? '处理中...' : '提交申请'}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}

// mutations
function useDepositApplyMutation(queryClient: ReturnType<typeof useQueryClient>, toast: ReturnType<typeof useToast>['toast']) {
  return useMutation({
    mutationFn: async (params: {
      amount: string;
      tx_hash: string;
      to_address: string;
      from_address?: string;
      chain?: string;
    }) => {
      return applyDeposit({
        amount: params.amount,
        tx_hash: params.tx_hash,
        to_address: params.to_address,
        from_address: params.from_address,
        chain: params.chain ?? 'TRC20',
      });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['my-deposit-records'] });
      queryClient.invalidateQueries({ queryKey: ['merchant-info'] });
    },
    onError: (e: any) => {
      toast({ title: '提交失败', description: e?.message || '请稍后重试', variant: 'destructive' });
    },
  });
}

function useWithdrawApplyMutation(queryClient: ReturnType<typeof useQueryClient>, toast: ReturnType<typeof useToast>['toast']) {
  return useMutation({
    mutationFn: async (params: { amount: string; toAddress: string; payPassword: string }) => {
      return applyWithdraw({ amount: params.amount, to_address: params.toAddress, chain: 'TRC20', pay_password: params.payPassword });
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['my-withdraw-records'] });
      queryClient.invalidateQueries({ queryKey: ['merchant-info'] });
    },
    onError: (e: any) => {
      toast({ title: '提交失败', description: e?.message || '请稍后重试', variant: 'destructive' });
    },
  });
}
