'use client';

import { useState, useEffect } from 'react';
import { useRouter } from 'next/navigation';
import { Header } from '@/components/layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { User, ChevronRight, LogOut, Shield, FileText, Settings, Key, CreditCard, History, Store, UserPlus, AlertTriangle, Award, Mail, BookOpen } from 'lucide-react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter } from '@/components/ui/dialog';
import { useUserStore } from '@/stores/user';
import { useAuthStore } from '@/stores/auth';
import { useLogout } from '@/hooks/api';
import { useCurrentUser } from '@/hooks/api/use-auth';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import { cn } from '@/lib/utils';
import { BindEmailDialog } from '@/components/bind-email-dialog';

export default function ProfilePage() {
  const router = useRouter();
  const user = useUserStore((s) => s.user);
  const role = useUserStore((s) => s.role);
  const setRole = useUserStore((s) => s.setRole);
  const logout = useLogout();
  const { refetch: refetchUser } = useCurrentUser();
  const [showBindEmail, setShowBindEmail] = useState(false);
  const [showLogoutConfirm, setShowLogoutConfirm] = useState(false);

  const { data: merchantData } = useQuery({
    queryKey: ['merchant-status-profile'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/apply/status');
      return res.data;
    },
    enabled: !!user?.isMerchant,
  });
  const merchantStatus = merchantData?.status;
  const isMerchantRejected = merchantStatus === 2;
  const isMerchantPending = merchantStatus === 0;
  const isMerchantActive = merchantStatus === 1;
  const showGaCommission = merchantData?.is_general_agent ||
    (merchantData?.ga_commission && Number(merchantData.ga_commission.total_earned) > 0);

  useEffect(() => {
    if (user?.isMerchant && role !== 'merchant') {
      setRole('merchant');
    }
  }, [user?.isMerchant, role, setRole]);

  const handleLogout = async () => {
    await logout.mutateAsync();
    router.replace('/login');
  };

  // 会员菜单
  const memberMenuItems = [
    { icon: FileText, label: '我的订单', href: '/order', desc: '查看所有订单' },
    ...(user?.isMerchant && isMerchantActive ? [{ icon: Store, label: '承兑商中心', href: '/merchant/listing', desc: '管理挂单和保证金', switchRole: true }] : []),
    ...(showGaCommission ? [{ icon: Award, label: '总代理佣金', href: '/merchant/ga-commission', desc: '查看佣金明细', switchRole: true }] : []),
    { icon: UserPlus, label: '邀请好友', href: '/invite', desc: '分享邀请码赚收益' },
    { icon: CreditCard, label: '提现记录', href: '/withdraw/history', desc: '查看提现记录' },
    { icon: History, label: '资产流水', href: '/asset/history', desc: '查看资产变动' },
    { icon: Shield, label: '实名认证', href: '/kyc', desc: 'KYC身份认证' },
    { icon: Key, label: '安全设置', href: '/security', desc: '修改密码' },
    { icon: BookOpen, label: '新手指南', href: '/guide', desc: '快速了解平台使用方法' },
  ];

  // 承兑商菜单（仅活跃承兑商显示完整菜单）
  const merchantMenuItems = isMerchantActive ? [
    { icon: Store, label: '承兑商中心', href: '/merchant/listing', desc: '挂单管理' },
    ...(showGaCommission ? [{ icon: Award, label: '总代理佣金', href: '/merchant/ga-commission', desc: '查看佣金明细' }] : []),
    { icon: CreditCard, label: '收款方式', href: '/asset/payment-methods', desc: '管理银行卡/支付宝/微信' },
    { icon: UserPlus, label: '邀请好友', href: '/invite', desc: '邀请好友赚代理分润' },
    { icon: History, label: '资产流水', href: '/asset/history', desc: '查看资产变动' },
    { icon: Key, label: '安全设置', href: '/security', desc: '修改密码' },
    { icon: BookOpen, label: '新手指南', href: '/guide', desc: '快速了解平台使用方法' },
  ] : [
    { icon: FileText, label: '我的订单', href: '/order', desc: '查看所有订单' },
    { icon: UserPlus, label: '邀请好友', href: '/invite', desc: '分享邀请码赚收益' },
    { icon: History, label: '资产流水', href: '/asset/history', desc: '查看资产变动' },
    { icon: Shield, label: '实名认证', href: '/kyc', desc: 'KYC身份认证' },
    { icon: Key, label: '安全设置', href: '/security', desc: '修改密码' },
    { icon: BookOpen, label: '新手指南', href: '/guide', desc: '快速了解平台使用方法' },
  ];

  const menuItems = role === 'merchant' ? merchantMenuItems : memberMenuItems;

  return (
    <div>
      <Header title="我的" />

      <div className="p-4 space-y-4">
        {/* 用户信息 */}
        <Card>
          <CardContent className="p-4">
            <div className="flex items-center gap-4">
              <div className="w-16 h-16 rounded-full bg-secondary flex items-center justify-center">
                <User className="w-8 h-8 text-muted-foreground" />
              </div>
              <div className="flex-1 min-w-0">
                <div className="text-lg font-medium">{user?.username || '未登录'}</div>
                {user?.phone && <div className="text-sm text-muted-foreground">{user.phone}</div>}
                <div className="flex items-center gap-1.5 mt-0.5">
                  <Mail className="w-3.5 h-3.5 text-muted-foreground flex-shrink-0" />
                  {user?.email ? (
                    <span className="text-sm text-muted-foreground truncate">{user.email}</span>
                  ) : (
                    <button
                      onClick={() => setShowBindEmail(true)}
                      className="text-sm text-primary hover:underline"
                    >
                      未绑定邮箱，点击绑定
                    </button>
                  )}
                </div>
                <div className="mt-1 flex items-center gap-2">
                  <span
                    className={cn(
                      'text-xs px-2 py-0.5 rounded',
                      role === 'merchant' ? 'bg-primary/20 text-primary' : 'bg-buy/20 text-buy'
                    )}
                  >
                    {role === 'merchant' ? '承兑商' : '会员'}
                  </span>
                  {user?.is_frozen && (
                    <span className="text-xs px-2 py-0.5 rounded bg-red-500/20 text-red-500 font-medium">
                      冻结中
                    </span>
                  )}
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* 冻结状态提示 */}
        {user?.is_frozen && (
          <Card className="border-red-500/50 bg-red-500/10">
            <CardContent className="p-4">
              <div className="flex items-start gap-3">
                <AlertTriangle className="w-5 h-5 text-red-500 mt-0.5 flex-shrink-0" />
                <div>
                  <div className="font-medium text-red-500">账号已被冻结</div>
                  <div className="text-sm text-red-400 mt-1">冻结期间仅可查看数据，无法进行任何操作</div>
                  {user.freeze_reason && (
                    <div className="text-sm text-red-400 mt-1">原因：{user.freeze_reason}</div>
                  )}
                  {user.freeze_until && (
                    <div className="text-sm text-red-400 mt-1">
                      解冻时间：{new Date(user.freeze_until).toLocaleString('zh-CN')}
                    </div>
                  )}
                </div>
              </div>
            </CardContent>
          </Card>
        )}

        {/* 角色切换 - 承兑商后不再显示 */}

        {/* 承兑商申请入口 */}
        {(!user?.isMerchant || isMerchantRejected || isMerchantPending) && (
          <Card className={cn(
            'bg-primary/5',
            isMerchantRejected ? 'border-destructive/50' : isMerchantPending ? 'border-amber-500/50' : 'border-primary/50'
          )}>
            <CardContent className="p-0">
              <button
                onClick={() => router.push(isMerchantRejected ? '/merchant/apply' : isMerchantPending ? '/merchant/apply/status' : '/merchant/apply')}
                className="w-full flex items-center justify-between p-4 hover:bg-primary/10 transition-colors"
              >
                <div className="flex items-center gap-3">
                  <div className={cn(
                    'w-10 h-10 rounded-lg flex items-center justify-center',
                    isMerchantRejected ? 'bg-destructive/20' : isMerchantPending ? 'bg-amber-500/20' : 'bg-primary/20'
                  )}>
                    <Store className={cn(
                      'w-5 h-5',
                      isMerchantRejected ? 'text-destructive' : isMerchantPending ? 'text-amber-500' : 'text-primary'
                    )} />
                  </div>
                  <div className="text-left">
                    <div className={cn(
                      'font-medium',
                      isMerchantRejected ? 'text-destructive' : isMerchantPending ? 'text-amber-500' : 'text-primary'
                    )}>
                      {isMerchantRejected ? '重新申请承兑商' : isMerchantPending ? '审核中...' : '申请成为承兑商'}
                    </div>
                    <div className="text-xs text-muted-foreground">
                      {isMerchantRejected ? '上次申请未通过，点击重新提交' : isMerchantPending ? '您的申请正在审核中，请耐心等待' : '发布挂单赚取差价'}
                    </div>
                  </div>
                </div>
                <ChevronRight className={cn(
                  'w-5 h-5',
                  isMerchantRejected ? 'text-destructive' : isMerchantPending ? 'text-amber-500' : 'text-primary'
                )} />
              </button>
            </CardContent>
          </Card>
        )}

        {/* 功能菜单 */}
        <Card>
          <CardContent className="p-0">
            {menuItems.map((item, index) => (
              <button
                key={item.label}
                onClick={() => {
                  if ('switchRole' in item && item.switchRole && role !== 'merchant') {
                    setRole('merchant');
                  }
                  router.push(item.href);
                }}
                className={cn(
                  'w-full flex items-center justify-between p-4 hover:bg-secondary transition-colors',
                  index !== menuItems.length - 1 && 'border-b border-border'
                )}
              >
                <div className="flex items-center gap-3">
                  <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
                    <item.icon className="w-5 h-5 text-primary" />
                  </div>
                  <div className="text-left">
                    <div className="font-medium">{item.label}</div>
                    <div className="text-xs text-muted-foreground">{item.desc}</div>
                  </div>
                </div>
                <ChevronRight className="w-5 h-5 text-muted-foreground" />
              </button>
            ))}
          </CardContent>
        </Card>

        {/* 退出登录 */}
        <Button
          variant="secondary"
          className="w-full"
          onClick={() => setShowLogoutConfirm(true)}
          disabled={logout.isPending}
        >
          <LogOut className="w-4 h-4 mr-2" />
          退出登录
        </Button>
      </div>

      {/* 退出登录确认弹框 */}
      <Dialog open={showLogoutConfirm} onOpenChange={setShowLogoutConfirm}>
        <DialogContent className="max-w-xs rounded-xl">
          <DialogHeader>
            <DialogTitle>退出登录</DialogTitle>
            <DialogDescription>确定要退出当前账号吗？</DialogDescription>
          </DialogHeader>
          <DialogFooter className="flex-row gap-3 sm:gap-3">
            <Button variant="outline" className="flex-1" onClick={() => setShowLogoutConfirm(false)}>
              取消
            </Button>
            <Button
              variant="destructive"
              className="flex-1"
              disabled={logout.isPending}
              onClick={async () => {
                await handleLogout();
                setShowLogoutConfirm(false);
              }}
            >
              {logout.isPending ? '退出中...' : '确定退出'}
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <BindEmailDialog
        open={showBindEmail}
        onClose={() => setShowBindEmail(false)}
        onSuccess={() => refetchUser()}
      />
    </div>
  );
}
