'use client';

import { useState, useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useToast } from '@/components/ui/use-toast';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import api from '@/lib/api';
import { Upload, CheckCircle2, AlertCircle, Info, Loader2, X, Copy, CheckCheck, Shield, ShieldAlert } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { copyToClipboard } from '@/lib/utils';

export default function MerchantApplyPage() {
  const router = useRouter();
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [formData, setFormData] = useState({
    wallet_address: '',
    deposit_amount: '',
    deposit_tx_hash: '',
    business_license: '',
  });
  const [prefilled, setPrefilled] = useState(false);
  const [uploading, setUploading] = useState<Record<string, boolean>>({});
  const [copied, setCopied] = useState(false);

  const { data: statusData, isLoading: statusLoading } = useQuery({
    queryKey: ['merchant-apply-status'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/apply/status');
      return res.data;
    },
    staleTime: 0,
    refetchOnMount: 'always',
  });

  const { data: requirementsData } = useQuery({
    queryKey: ['merchant-apply-requirements'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/apply/requirements');
      return res.data;
    },
  });

  const { data: kycInfo, isLoading: kycLoading } = useQuery({
    queryKey: ['kyc-info-for-merchant'],
    queryFn: async () => {
      const res = await api.get('/escrow/user/kyc/info');
      return res.data;
    },
    retry: false,
  });

  // 预填之前的申请数据（被拒绝时）
  useEffect(() => {
    if (statusData && (statusData.status === 2 || statusData.status === 3) && !prefilled) {
      setFormData(prev => ({
        wallet_address: statusData.wallet_address || prev.wallet_address,
        deposit_amount: statusData.deposit_amount ? String(statusData.deposit_amount) : prev.deposit_amount,
        deposit_tx_hash: statusData.deposit_tx_hash || prev.deposit_tx_hash,
        business_license: statusData.business_license || prev.business_license,
      }));
      setPrefilled(true);
    }
  }, [statusData, prefilled]);

  const applyMutation = useMutation({
    mutationFn: async (data: typeof formData) => {
      const res = await api.post('/escrow/merchant/apply', data);
      return res.data;
    },
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['merchant-apply-status'] });
      queryClient.invalidateQueries({ queryKey: ['merchant-status-profile'] });
      queryClient.invalidateQueries({ queryKey: ['currentUser'] });
      toast({
        title: '申请提交成功',
        description: '请等待管理员审核，审核时间：1-3个工作日',
      });
      router.push('/merchant/apply/status');
    },
    onError: (error: any) => {
      const errorMessage =
        error?.response?.data?.message ||
        error?.message ||
        '网络错误或服务器未响应，请稍后重试';

      if (error?.response?.data?.data?.need_kyc) {
        toast({
          title: '请先完成实名认证',
          description: '申请承兑商前需要完成实名认证（KYC）',
          variant: 'destructive',
        });
        router.push('/kyc');
        return;
      }

      toast({
        title: '申请提交失败',
        description: errorMessage,
        variant: 'destructive',
      });
    },
  });

  const handleUpload = async (field: string, file: File) => {
    if (!file) return;

    if (!file.type.startsWith('image/')) {
      toast({ title: '文件类型错误', description: '请上传图片文件', variant: 'destructive' });
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      toast({ title: '文件过大', description: '图片大小不能超过5MB', variant: 'destructive' });
      return;
    }

    setUploading({ ...uploading, [field]: true });
    try {
      const uploadFormData = new FormData();
      uploadFormData.append('image', file);
      uploadFormData.append('type', 'kyc');

      const response = await fetch('/api/escrow/upload/image', {
        method: 'POST',
        body: uploadFormData,
        headers: { 'Authorization': `Bearer ${localStorage.getItem('auth-token')}` },
      });
      const result = await response.json();

      if (result.code === 0) {
        setFormData(prev => ({ ...prev, [field]: result.data.url }));
        toast({ title: '上传成功', description: '图片已上传' });
      } else {
        throw new Error(result.message || '上传失败');
      }
    } catch (error: any) {
      toast({ title: '上传失败', description: error.message || '请稍后重试', variant: 'destructive' });
    } finally {
      setUploading(prev => ({ ...prev, [field]: false }));
    }
  };

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();

    if (!kycInfo) {
      toast({
        title: '请先完成实名认证',
        description: '申请承兑商前需要完成实名认证（KYC）',
        variant: 'destructive',
      });
      router.push('/kyc');
      return;
    }

    if (!formData.wallet_address || !formData.deposit_tx_hash) {
      toast({ title: '请填写完整信息', description: '请填写钱包地址和转账哈希', variant: 'destructive' });
      return;
    }
    applyMutation.mutate(formData);
  };

  if (statusLoading || kycLoading) {
    return (
      <div className="container max-w-4xl mx-auto p-6">
        <Card className="p-8">
          <div className="text-center">
            <Loader2 className="w-12 h-12 mx-auto text-primary animate-spin" />
            <p className="mt-4 text-muted-foreground">加载中...</p>
          </div>
        </Card>
      </div>
    );
  }

  const kycApproved = statusData?.kyc_approved ?? !!kycInfo;

  if (!kycApproved) {
    return (
      <div className="container max-w-4xl mx-auto p-6">
        <Card className="p-8">
          <div className="text-center space-y-6">
            <ShieldAlert className="w-20 h-20 mx-auto text-destructive" />
            <h2 className="text-3xl font-bold">需要先完成实名认证</h2>
            <p className="text-muted-foreground text-lg">
              申请成为承兑商前，您需要先完成实名认证（KYC）。<br />
              请上传身份证正反面照片及手持身份证照片。
            </p>
            <div className="flex gap-4 justify-center pt-4">
              <Button size="lg" className="text-lg px-10" onClick={() => router.push('/kyc')}>
                <Shield className="w-5 h-5 mr-2" />
                前往实名认证
              </Button>
              <Button size="lg" variant="outline" className="text-lg px-10" onClick={() => router.back()}>
                返回
              </Button>
            </div>
          </div>
        </Card>
      </div>
    );
  }

  if (statusData?.has_applied) {
    const status = statusData.status;
    const isApproved = status === 1;
    const isRejected = status === 2;
    const isFrozen = status === 3;

    if (!isRejected && !isFrozen) {
      return (
        <div className="container max-w-4xl mx-auto p-6">
          <Card className="p-8">
            <div className="text-center space-y-6">
              <CheckCircle2 className="w-20 h-20 mx-auto text-[hsl(var(--success))]" />
              <h2 className="text-3xl font-bold">您已提交承兑商申请</h2>
              <p className="text-muted-foreground text-lg">
                当前状态：<span className="font-semibold text-primary">{statusData.status_text}</span>
              </p>
              {statusData.admin_note && (
                <Alert>
                  <Info className="h-6 w-6" />
                  <AlertDescription className="text-lg">{statusData.admin_note}</AlertDescription>
                </Alert>
              )}
              <div className="flex gap-4 justify-center pt-4">
                {isApproved ? (
                  <>
                    <Button size="lg" className="text-lg px-10" onClick={() => router.push('/merchant')}>
                      进入承兑商中心
                    </Button>
                    <Button size="lg" variant="outline" className="text-lg px-10" onClick={() => router.push('/')}>
                      返回首页
                    </Button>
                  </>
                ) : (
                  <>
                    <Button size="lg" className="text-lg px-10" onClick={() => router.push('/merchant/apply/status')}>
                      查看申请状态
                    </Button>
                    <Button size="lg" variant="outline" className="text-lg px-10" onClick={() => router.push('/')}>
                      返回首页
                    </Button>
                  </>
                )}
              </div>
            </div>
          </Card>
        </div>
      );
    }
  }

  const requirements = requirementsData || {};
  const reapplyStatus = statusData?.has_applied ? statusData.status : null;
  const isReapplying = reapplyStatus === 2 || reapplyStatus === 3;
  const rejectionNote = isReapplying ? statusData?.admin_note : null;
  const reapplyHeadline = reapplyStatus === 3 ? '账户当前为冻结状态' : '上次申请被拒绝';

  const UploadBox = ({ field, label }: { field: string; label: string }) => {
    const url = (formData as any)[field];
    return (
      <div>
        <Label>{label}</Label>
        <div className="mt-2">
          {url ? (
            <div className="relative border border-border rounded-lg overflow-hidden">
              <img src={url} alt={label} className="w-full h-40 object-cover" />
              <button
                type="button"
                onClick={() => setFormData({ ...formData, [field]: '' })}
                className="absolute top-2 right-2 bg-destructive text-white rounded-full p-1 hover:opacity-80"
              >
                <X className="w-4 h-4" />
              </button>
            </div>
          ) : (
            <label className="block border-2 border-dashed border-border rounded-lg p-4 text-center hover:border-primary cursor-pointer transition-colors">
              <input
                type="file"
                accept="image/*"
                className="hidden"
                onChange={(e) => {
                  const file = e.target.files?.[0];
                  if (file) handleUpload(field, file);
                }}
                disabled={uploading[field]}
              />
              {uploading[field] ? (
                <Loader2 className="w-8 h-8 mx-auto text-primary animate-spin" />
              ) : (
                <>
                  <Upload className="w-8 h-8 mx-auto text-muted-foreground" />
                  <p className="text-sm text-muted-foreground mt-2">点击上传</p>
                </>
              )}
            </label>
          )}
        </div>
      </div>
    );
  };

  return (
    <div className="container max-w-4xl mx-auto p-6 space-y-6">
      <div>
        <h1 className="text-3xl font-bold">申请成为承兑商</h1>
        <p className="text-muted-foreground mt-2 text-lg">填写以下信息，提交申请后等待审核</p>
      </div>

      {isReapplying && (
        <Alert className="border-destructive/50 bg-destructive/10">
          <AlertCircle className="h-6 w-6 text-destructive" />
          <AlertDescription className="text-lg">
            <p className="font-semibold text-destructive mb-2">{reapplyHeadline}</p>
            {rejectionNote && <p className="text-destructive/80">{rejectionNote}</p>}
            <p className="text-destructive/70 mt-2">请根据以上原因修改资料后重新提交申请</p>
          </AlertDescription>
        </Alert>
      )}

      {/* 申请要求 */}
      <Card className="p-6 border-primary/30">
        <h3 className="font-semibold text-xl mb-3 flex items-center gap-2 text-primary">
          <Info className="w-6 h-6" />
          申请要求
        </h3>
        <ul className="space-y-2 text-base text-card-foreground">
          {requirements.rules?.map((rule: string, index: number) => (
            <li key={index} className="flex items-start gap-2">
              <span className="text-primary text-lg">•</span>
              <span>{rule}</span>
            </li>
          ))}
        </ul>
      </Card>

      {/* 实名认证信息（从KYC自动获取，只读展示） */}
      {kycInfo && (
        <Card className="p-6 border-green-500/30 bg-green-500/5">
          <h3 className="font-semibold text-xl mb-4 flex items-center gap-2 text-green-600">
            <CheckCircle2 className="w-6 h-6" />
            实名认证信息（已通过认证）
          </h3>
          <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div>
              <Label className="text-base text-muted-foreground">真实姓名</Label>
              <div className="mt-1 px-3 py-2 bg-muted rounded-md text-base font-medium">
                {kycInfo.realName}
              </div>
            </div>
            <div>
              <Label className="text-base text-muted-foreground">身份证号</Label>
              <div className="mt-1 px-3 py-2 bg-muted rounded-md text-base font-medium font-mono">
                {kycInfo.idCardMasked}
              </div>
            </div>
          </div>
          <div className="grid grid-cols-3 gap-4">
            {kycInfo.idCardFront && (
              <div>
                <p className="text-sm text-muted-foreground mb-1">身份证正面</p>
                <div className="border border-border rounded-lg overflow-hidden">
                  <img src={kycInfo.idCardFront} alt="身份证正面" className="w-full h-28 object-cover" />
                </div>
              </div>
            )}
            {kycInfo.idCardBack && (
              <div>
                <p className="text-sm text-muted-foreground mb-1">身份证反面</p>
                <div className="border border-border rounded-lg overflow-hidden">
                  <img src={kycInfo.idCardBack} alt="身份证反面" className="w-full h-28 object-cover" />
                </div>
              </div>
            )}
            {kycInfo.idCardHand && (
              <div>
                <p className="text-sm text-muted-foreground mb-1">手持身份证</p>
                <div className="border border-border rounded-lg overflow-hidden">
                  <img src={kycInfo.idCardHand} alt="手持身份证" className="w-full h-28 object-cover" />
                </div>
              </div>
            )}
          </div>
          <p className="text-sm text-muted-foreground mt-3">
            以上信息来自您的实名认证，申请承兑商时将自动使用
          </p>
        </Card>
      )}

      {/* 平台充值地址 */}
      {requirements.platform_address && (
        <Card className="p-4 md:p-6 border-[hsl(var(--accent))]/40 bg-[hsl(var(--accent))]/5">
          <div className="flex flex-col items-center gap-4">
            <h3 className="text-base md:text-lg font-semibold text-[hsl(var(--accent))]">
              平台USDT充值地址（TRC-20）
            </h3>
            <div className="bg-white p-3 rounded-xl">
              <QRCodeSVG
                value={requirements.platform_address}
                size={140}
                level="H"
                includeMargin={false}
              />
            </div>
            <div className="w-full">
              <div className="flex items-center gap-2 bg-card rounded-lg px-3 py-2.5 border border-border">
                <code className="text-xs md:text-sm font-mono flex-1 break-all select-all text-foreground leading-relaxed">
                  {requirements.platform_address}
                </code>
                <button
                  type="button"
                  className="shrink-0 p-2 rounded-md hover:bg-secondary transition-colors"
                  onClick={async () => {
                    await copyToClipboard(requirements.platform_address);
                    setCopied(true);
                    setTimeout(() => setCopied(false), 2000);
                  }}
                >
                  {copied ? (
                    <CheckCheck className="w-5 h-5 text-[hsl(var(--success))]" />
                  ) : (
                    <Copy className="w-5 h-5 text-muted-foreground" />
                  )}
                </button>
              </div>
              <p className="text-xs md:text-sm text-muted-foreground mt-2 text-center">
                请先向此地址转入保证金（最低 <span className="text-[hsl(var(--accent))] font-semibold">{requirements.min_deposit} USDT</span>），转账成功后将 TxHash 填入下方表单
              </p>
            </div>
          </div>
        </Card>
      )}

      {/* 申请表单 */}
      <form onSubmit={handleSubmit}>
        <Card className="p-6 space-y-6">
          {/* 保证金信息 */}
          <div>
            <h3 className="font-semibold text-xl mb-4">保证金信息</h3>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="wallet_address">您的TRON钱包地址 *</Label>
                <Input
                  id="wallet_address"
                  value={formData.wallet_address}
                  onChange={(e) => setFormData({ ...formData, wallet_address: e.target.value })}
                  placeholder="T开头的34位地址"
                  maxLength={34}
                  required
                />
                <p className="text-xs text-muted-foreground mt-1">您的TRON链钱包地址（T开头），用于后续资金结算</p>
              </div>
              <div>
                <Label htmlFor="deposit_amount">保证金金额 (USDT) *</Label>
                <Input
                  id="deposit_amount"
                  type="text"
                  inputMode="decimal"
                  value={formData.deposit_amount}
                  onChange={(e) => {
                    const v = e.target.value;
                    if (v === '' || /^\d*\.?\d*$/.test(v)) setFormData({ ...formData, deposit_amount: v });
                  }}
                  placeholder={`最低${requirements.min_deposit || ''} USDT`}
                  required
                />
              </div>
              <div className="md:col-span-2">
                <Label htmlFor="deposit_tx_hash">转账交易哈希 (TxHash) *</Label>
                <Input
                  id="deposit_tx_hash"
                  value={formData.deposit_tx_hash}
                  onChange={(e) => setFormData({ ...formData, deposit_tx_hash: e.target.value })}
                  placeholder="64位交易哈希"
                  maxLength={64}
                  required
                />
                <p className="text-xs text-muted-foreground mt-1">向上方平台地址转入保证金后，将交易哈希粘贴到此处</p>
              </div>
            </div>
          </div>

          {/* 营业执照（可选） */}
          <UploadBox field="business_license" label="营业执照（企业承兑商选填）" />

          {/* 提交 */}
          <div className="flex gap-4">
            <Button
              type="submit"
              size="lg"
              className="flex-1 text-lg h-12"
              disabled={applyMutation.isPending}
            >
              {applyMutation.isPending ? '提交中...' : (isReapplying ? '重新提交申请' : '提交申请')}
            </Button>
            <Button
              type="button"
              size="lg"
              variant="outline"
              className="text-lg h-12 px-8"
              onClick={() => router.back()}
            >
              取消
            </Button>
          </div>
        </Card>
      </form>
    </div>
  );
}
