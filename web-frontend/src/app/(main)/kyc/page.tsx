'use client';

import { useState, useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import * as z from 'zod';
import { Header } from '@/components/layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useToast } from '@/components/ui/use-toast';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Shield, Upload, CheckCircle, Clock, XCircle } from 'lucide-react';
import api from '@/lib/api';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

const kycSchema = z.object({
  realName: z.string().min(2, '请输入真实姓名'),
  idCard: z.string().regex(/^[1-9]\d{5}(18|19|20)\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])\d{3}[\dXx]$/, '请输入有效的身份证号'),
});

type KycForm = z.infer<typeof kycSchema>;

export default function KycPage() {
  const { toast } = useToast();
  const queryClient = useQueryClient();
  const [idCardFront, setIdCardFront] = useState<File | null>(null);
  const [idCardBack, setIdCardBack] = useState<File | null>(null);
  const [idCardHand, setIdCardHand] = useState<File | null>(null);
  const [idCardFrontPreview, setIdCardFrontPreview] = useState<string>('');
  const [idCardBackPreview, setIdCardBackPreview] = useState<string>('');
  const [idCardHandPreview, setIdCardHandPreview] = useState<string>('');

  // 获取KYC状态
  // 注意：axios 响应拦截器已返回响应体 { code, message, data }，此处的 response 就是这个对象
  const { data: kycStatus } = useQuery({
    queryKey: ['kyc-status'],
    queryFn: async () => {
      const response = await api.get<{ code: number; data: any }>('/escrow/user/kyc/status');
      return response.data;
    },
  });

  const {
    register,
    handleSubmit,
    reset,
    formState: { errors },
  } = useForm<KycForm>({
    resolver: zodResolver(kycSchema),
  });

  // 被拒绝时预填旧数据
  useEffect(() => {
    if (kycStatus?.status === 'rejected') {
      reset({
        realName: kycStatus.realNameFull || '',
        idCard: kycStatus.idCardFull || '',
      });
      if (kycStatus.idCardFront) setIdCardFrontPreview(kycStatus.idCardFront);
      if (kycStatus.idCardBack) setIdCardBackPreview(kycStatus.idCardBack);
      if (kycStatus.idCardHand) setIdCardHandPreview(kycStatus.idCardHand);
    }
  }, [kycStatus, reset]);

  // 上传图片
  const uploadImage = async (file: File): Promise<string> => {
    const formData = new FormData();
    formData.append('file', file);
    formData.append('type', 'kyc');
    const response = await api.post<{ code: number; data: { url: string } }>(
      '/escrow/upload/image',
      formData,
      {
        headers: { 'Content-Type': 'multipart/form-data' },
        timeout: 60000,
      }
    );
    if (!response?.data?.url) {
      throw new Error('上传失败，未返回图片地址');
    }
    return response.data.url;
  };

  // 提交KYC
  const submitKyc = useMutation({
    mutationFn: async (data: KycForm & { idCardFrontUrl: string; idCardBackUrl: string; idCardHandUrl: string }) => {
      return api.post('/escrow/user/kyc/submit', data);
    },
  });

  const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>, type: 'front' | 'back' | 'hand') => {
    const file = e.target.files?.[0];
    if (!file) return;

    if (!file.type.startsWith('image/')) {
      toast({
        title: '文件类型错误',
        description: '请选择图片文件',
        variant: 'destructive',
      });
      return;
    }

    if (file.size > 5 * 1024 * 1024) {
      toast({
        title: '文件过大',
        description: '图片大小不能超过5MB',
        variant: 'destructive',
      });
      return;
    }

    const reader = new FileReader();
    reader.onloadend = () => {
      if (type === 'front') {
        setIdCardFront(file);
        setIdCardFrontPreview(reader.result as string);
      } else if (type === 'back') {
        setIdCardBack(file);
        setIdCardBackPreview(reader.result as string);
      } else {
        setIdCardHand(file);
        setIdCardHandPreview(reader.result as string);
      }
    };
    reader.readAsDataURL(file);
  };

  const onSubmit = async (data: KycForm) => {
    const hasFrontFile = !!idCardFront;
    const hasBackFile = !!idCardBack;
    const hasHandFile = !!idCardHand;
    const hasFrontPreview = !!idCardFrontPreview;
    const hasBackPreview = !!idCardBackPreview;
    const hasHandPreview = !!idCardHandPreview;

    if ((!hasFrontFile && !hasFrontPreview) || (!hasBackFile && !hasBackPreview) || (!hasHandFile && !hasHandPreview)) {
      toast({
        title: '请上传身份证照片',
        description: '请上传身份证正面、反面及手持身份证照片',
        variant: 'destructive',
      });
      return;
    }

    try {
      toast({ title: '提交中...', description: '正在处理...' });

      let frontUrl: string = idCardFrontPreview;
      let backUrl: string = idCardBackPreview;
      let handUrl: string = idCardHandPreview;
      try {
        const uploads = await Promise.all([
          hasFrontFile ? uploadImage(idCardFront) : Promise.resolve(idCardFrontPreview),
          hasBackFile ? uploadImage(idCardBack) : Promise.resolve(idCardBackPreview),
          hasHandFile ? uploadImage(idCardHand) : Promise.resolve(idCardHandPreview),
        ]);
        frontUrl = uploads[0];
        backUrl = uploads[1];
        handUrl = uploads[2];
      } catch (uploadErr: any) {
        console.error('图片上传失败:', uploadErr);
        toast({
          title: '图片上传失败',
          description: uploadErr?.message || '请检查网络后重试',
          variant: 'destructive',
        });
        return;
      }

      await submitKyc.mutateAsync({
        ...data,
        idCardFrontUrl: frontUrl,
        idCardBackUrl: backUrl,
        idCardHandUrl: handUrl,
      });

      toast({
        title: '提交成功',
        description: '您的实名认证申请已提交，请等待审核',
      });

      await queryClient.invalidateQueries({ queryKey: ['kyc-status'] });
      await queryClient.invalidateQueries({ queryKey: ['kyc-info-for-merchant'] });
    } catch (error: any) {
      console.error('KYC提交失败:', error);
      toast({
        title: '提交失败',
        description: error?.message || '认证提交失败，请稍后重试',
        variant: 'destructive',
      });
    }
  };

  if (kycStatus?.status === 'approved') {
    return (
      <div>
        <Header title="实名认证" />
        <div className="p-4 space-y-4">
          <Card>
            <CardContent className="p-6 text-center">
              <CheckCircle className="w-16 h-16 text-green-500 mx-auto mb-4" />
              <h3 className="text-xl font-semibold mb-2">已完成实名认证</h3>
              <p className="text-muted-foreground mb-4">
                姓名：{kycStatus.realName}
              </p>
              <p className="text-muted-foreground mb-4">
                身份证号：{kycStatus.idCard}
              </p>
              <p className="text-sm text-muted-foreground">
                认证时间：{new Date(kycStatus.approvedAt).toLocaleString('zh-CN')}
              </p>
            </CardContent>
          </Card>
          {(kycStatus.idCardFront || kycStatus.idCardBack || kycStatus.idCardHand) && (
            <Card>
              <CardHeader>
                <CardTitle className="text-base">已上传证件</CardTitle>
              </CardHeader>
              <CardContent>
                <div className="grid grid-cols-3 gap-3">
                  {kycStatus.idCardFront && (
                    <div>
                      <p className="text-xs text-muted-foreground mb-1">身份证正面</p>
                      <img src={kycStatus.idCardFront} alt="身份证正面" className="w-full h-24 object-cover rounded-lg border" />
                    </div>
                  )}
                  {kycStatus.idCardBack && (
                    <div>
                      <p className="text-xs text-muted-foreground mb-1">身份证反面</p>
                      <img src={kycStatus.idCardBack} alt="身份证反面" className="w-full h-24 object-cover rounded-lg border" />
                    </div>
                  )}
                  {kycStatus.idCardHand && (
                    <div>
                      <p className="text-xs text-muted-foreground mb-1">手持身份证</p>
                      <img src={kycStatus.idCardHand} alt="手持身份证" className="w-full h-24 object-cover rounded-lg border" />
                    </div>
                  )}
                </div>
              </CardContent>
            </Card>
          )}
        </div>
      </div>
    );
  }

  // 审核中
  if (kycStatus?.status === 'pending') {
    return (
      <div>
        <Header title="实名认证" />
        <div className="p-4">
          <Card>
            <CardContent className="p-6 text-center">
              <Clock className="w-16 h-16 text-yellow-500 mx-auto mb-4" />
              <h3 className="text-xl font-semibold mb-2">审核中</h3>
              <p className="text-muted-foreground">
                您的实名认证申请正在审核中，请耐心等待
              </p>
            </CardContent>
          </Card>
        </div>
      </div>
    );
  }

  const isRejected = kycStatus?.status === 'rejected';

  return (
    <div>
      <Header title="实名认证" />

      <div className="p-4 space-y-4">
        {isRejected ? (
          <Alert className="border-red-500/50 bg-red-500/10">
            <XCircle className="h-4 w-4 text-red-500" />
            <AlertDescription>
              <p className="font-semibold text-red-500">上次审核未通过</p>
              <p className="text-red-400 text-sm mt-1">原因：{kycStatus.rejectReason || '信息不符'}</p>
              <p className="text-muted-foreground text-sm mt-1">请修改信息后重新提交</p>
            </AlertDescription>
          </Alert>
        ) : (
          <Alert>
            <Shield className="h-4 w-4" />
            <AlertDescription>
              为了保障您的账户安全，请完成实名认证。认证信息将严格保密。
            </AlertDescription>
          </Alert>
        )}

        <Card>
          <CardHeader>
            <CardTitle>身份信息</CardTitle>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleSubmit(onSubmit)} className="space-y-4">
              <div>
                <Label htmlFor="realName">真实姓名</Label>
                <Input
                  id="realName"
                  placeholder="请输入真实姓名"
                  {...register('realName')}
                />
                {errors.realName && (
                  <p className="text-sm text-red-600 mt-1">{errors.realName.message}</p>
                )}
              </div>

              <div>
                <Label htmlFor="idCard">身份证号</Label>
                <Input
                  id="idCard"
                  placeholder="请输入身份证号"
                  {...register('idCard')}
                />
                {errors.idCard && (
                  <p className="text-sm text-red-600 mt-1">{errors.idCard.message}</p>
                )}
              </div>

              <div>
                <Label>身份证正面</Label>
                <div className="mt-2">
                  {idCardFrontPreview ? (
                    <div className="relative">
                      <img
                        src={idCardFrontPreview}
                        alt="身份证正面"
                        className="w-full h-48 object-cover rounded-lg"
                      />
                      <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        className="absolute top-2 right-2"
                        onClick={() => {
                          setIdCardFront(null);
                          setIdCardFrontPreview('');
                        }}
                      >
                        重新上传
                      </Button>
                    </div>
                  ) : (
                    <label className="flex flex-col items-center justify-center w-full h-48 border-2 border-dashed rounded-lg cursor-pointer hover:bg-secondary">
                      <Upload className="w-8 h-8 text-muted-foreground mb-2" />
                      <span className="text-sm text-muted-foreground">点击上传身份证正面</span>
                      <input
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(e) => handleFileChange(e, 'front')}
                      />
                    </label>
                  )}
                </div>
              </div>

              <div>
                <Label>身份证反面</Label>
                <div className="mt-2">
                  {idCardBackPreview ? (
                    <div className="relative">
                      <img
                        src={idCardBackPreview}
                        alt="身份证反面"
                        className="w-full h-48 object-cover rounded-lg"
                      />
                      <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        className="absolute top-2 right-2"
                        onClick={() => {
                          setIdCardBack(null);
                          setIdCardBackPreview('');
                        }}
                      >
                        重新上传
                      </Button>
                    </div>
                  ) : (
                    <label className="flex flex-col items-center justify-center w-full h-48 border-2 border-dashed rounded-lg cursor-pointer hover:bg-secondary">
                      <Upload className="w-8 h-8 text-muted-foreground mb-2" />
                      <span className="text-sm text-muted-foreground">点击上传身份证反面</span>
                      <input
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(e) => handleFileChange(e, 'back')}
                      />
                    </label>
                  )}
                </div>
              </div>

              <div>
                <Label>手持身份证照片</Label>
                <div className="mt-2">
                  {idCardHandPreview ? (
                    <div className="relative">
                      <img
                        src={idCardHandPreview}
                        alt="手持身份证"
                        className="w-full h-48 object-cover rounded-lg"
                      />
                      <Button
                        type="button"
                        variant="secondary"
                        size="sm"
                        className="absolute top-2 right-2"
                        onClick={() => {
                          setIdCardHand(null);
                          setIdCardHandPreview('');
                        }}
                      >
                        重新上传
                      </Button>
                    </div>
                  ) : (
                    <label className="flex flex-col items-center justify-center w-full h-48 border-2 border-dashed rounded-lg cursor-pointer hover:bg-secondary">
                      <Upload className="w-8 h-8 text-muted-foreground mb-2" />
                      <span className="text-sm text-muted-foreground">点击上传手持身份证照片</span>
                      <input
                        type="file"
                        accept="image/*"
                        className="hidden"
                        onChange={(e) => handleFileChange(e, 'hand')}
                      />
                    </label>
                  )}
                </div>
              </div>

              <Alert>
                <AlertDescription className="text-sm">
                  <p className="font-semibold mb-2">拍摄要求：</p>
                  <ul className="list-disc list-inside space-y-1">
                    <li>请确保身份证信息清晰可见</li>
                    <li>照片无反光、无遮挡</li>
                    <li>身份证在有效期内</li>
                    <li>手持身份证照片需本人手持证件正面，面部清晰可见</li>
                  </ul>
                </AlertDescription>
              </Alert>

              <Button
                type="submit"
                className="w-full"
                disabled={submitKyc.isPending}
              >
                {submitKyc.isPending ? '提交中...' : '提交认证'}
              </Button>
            </form>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
