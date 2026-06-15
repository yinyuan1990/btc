'use client';

import { useRouter } from 'next/navigation';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useQuery } from '@tanstack/react-query';
import api from '@/lib/api';
import {
  Wallet,
  ListOrdered,
  ShoppingCart,
  TrendingUp,
  Settings,
  ArrowUpCircle,
  ArrowDownCircle,
  DollarSign,
  Award
} from 'lucide-react';
import Link from 'next/link';

export default function MerchantCenterPage() {
  const router = useRouter();

  // 查询承兑商状态
  const { data: statusData, isLoading } = useQuery({
    queryKey: ['merchant-apply-status'],
    queryFn: async () => {
      const res = await api.get('/escrow/merchant/apply/status');
      return res.data;
    },
  });

  // 查询余额
  const { data: balanceData } = useQuery({
    queryKey: ['merchant-balance'],
    queryFn: async () => {
      const res = await api.get('/escrow/asset/balance');
      return res.data;
    },
  });

  if (isLoading) {
    return (
      <div className="container mx-auto p-6">
        <div className="text-center py-12">加载中...</div>
      </div>
    );
  }

  // 检查承兑商状态
  // queryFn 已取了响应的 .data 字段，故 statusData 形如 { has_applied, status, status_text, ... }
  const merchantStatus = statusData?.status;
  const hasMerchantAccess = Boolean(statusData?.has_applied) && merchantStatus === 1;

  // 如果未申请或申请未通过，跳转到对应页面
  if (!hasMerchantAccess) {
    if (merchantStatus === 0) {
      // 审核中
      router.push('/merchant/apply/status');
    } else if (merchantStatus === 2 || merchantStatus === 3) {
      // 被拒绝或被冻结：允许重新申请
      router.push('/merchant/apply');
    } else {
      // 未申请
      router.push('/merchant/apply');
    }
    return null;
  }

  const merchant = statusData;
  const balance = balanceData?.data || {};
  const gaCommission = merchant?.ga_commission;
  const isGA = merchant?.is_general_agent;

  return (
    <div className="container mx-auto p-6 space-y-6">
      {/* 页面标题 */}
      <div>
        <h1 className="text-2xl font-bold">承兑商中心</h1>
        <p className="text-gray-500 mt-1">管理您的挂单、订单和资产</p>
      </div>

      {/* 资产概览 */}
      <div className="grid grid-cols-1 md:grid-cols-4 gap-4">
        <Card className="p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm text-gray-500">可用余额</p>
              <p className="text-2xl font-bold mt-1">{balance.available_balance || '0.00'}</p>
              <p className="text-xs text-gray-400 mt-1">USDT</p>
            </div>
            <Wallet className="w-10 h-10 text-blue-500" />
          </div>
        </Card>

        <Card className="p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm text-gray-500">冻结金额</p>
              <p className="text-2xl font-bold mt-1">{balance.frozen_balance || '0.00'}</p>
              <p className="text-xs text-gray-400 mt-1">USDT</p>
            </div>
            <DollarSign className="w-10 h-10 text-orange-500" />
          </div>
        </Card>

        <Card className="p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm text-gray-500">保证金</p>
              <p className="text-2xl font-bold mt-1">{merchant.deposit_amount || '0.00'}</p>
              <p className="text-xs text-gray-400 mt-1">USDT</p>
            </div>
            <ArrowUpCircle className="w-10 h-10 text-green-500" />
          </div>
        </Card>

        <Card className="p-6">
          <div className="flex items-center justify-between">
            <div>
              <p className="text-sm text-gray-500">累计交易</p>
              <p className="text-2xl font-bold mt-1">{merchant.total_trade_count || 0}</p>
              <p className="text-xs text-gray-400 mt-1">笔</p>
            </div>
            <TrendingUp className="w-10 h-10 text-purple-500" />
          </div>
        </Card>
      </div>

      {/* 总代理佣金 */}
      {(isGA || (gaCommission && Number(gaCommission.total_earned) > 0)) ? (
        <Link href="/merchant/ga-commission">
          <Card className="p-6 hover:shadow-lg transition-shadow cursor-pointer border-amber-200 bg-gradient-to-r from-amber-50 to-orange-50">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-4">
                <Award className="w-10 h-10 text-amber-500" />
                <div>
                  <div className="flex items-center gap-2">
                    <p className="text-sm font-medium text-amber-700">总代理佣金</p>
                    {isGA && <span className="text-xs px-1.5 py-0.5 rounded bg-amber-500 text-white">总代理</span>}
                  </div>
                  <div className="flex items-center gap-6 mt-2">
                    <div>
                      <p className="text-xs text-gray-500">累计佣金</p>
                      <p className="text-lg font-bold text-amber-600">
                        {gaCommission ? Number(gaCommission.total_earned).toFixed(4) : '0.0000'} <span className="text-xs">USDT</span>
                      </p>
                    </div>
                    <div>
                      <p className="text-xs text-gray-500">已发放</p>
                      <p className="text-lg font-bold text-green-600">
                        {gaCommission ? Number(gaCommission.total_paid).toFixed(4) : '0.0000'} <span className="text-xs">USDT</span>
                      </p>
                    </div>
                    <div>
                      <p className="text-xs text-gray-500">待发放</p>
                      <p className="text-lg font-bold text-red-500">
                        {gaCommission ? Number(gaCommission.unpaid).toFixed(4) : '0.0000'} <span className="text-xs">USDT</span>
                      </p>
                    </div>
                  </div>
                </div>
              </div>
              <div className="text-amber-400 text-sm">查看明细 →</div>
            </div>
          </Card>
        </Link>
      ) : null}

      {/* 快捷操作 */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <Link href="/merchant/listing">
          <Card className="p-6 hover:shadow-lg transition-shadow cursor-pointer">
            <div className="flex flex-col items-center text-center space-y-3">
              <ListOrdered className="w-12 h-12 text-blue-500" />
              <h3 className="font-semibold">挂单管理</h3>
              <p className="text-sm text-gray-500">创建和管理您的买卖挂单</p>
            </div>
          </Card>
        </Link>

        <Link href="/merchant/orders">
          <Card className="p-6 hover:shadow-lg transition-shadow cursor-pointer">
            <div className="flex flex-col items-center text-center space-y-3">
              <ShoppingCart className="w-12 h-12 text-green-500" />
              <h3 className="font-semibold">订单管理</h3>
              <p className="text-sm text-gray-500">查看和处理交易订单</p>
            </div>
          </Card>
        </Link>

        <Link href="/merchant/balance">
          <Card className="p-6 hover:shadow-lg transition-shadow cursor-pointer">
            <div className="flex flex-col items-center text-center space-y-3">
              <Wallet className="w-12 h-12 text-purple-500" />
              <h3 className="font-semibold">资产管理</h3>
              <p className="text-sm text-gray-500">充值、提现和资产记录</p>
            </div>
          </Card>
        </Link>

        <Link href="/asset/payment-methods">
          <Card className="p-6 hover:shadow-lg transition-shadow cursor-pointer">
            <div className="flex flex-col items-center text-center space-y-3">
              <Settings className="w-12 h-12 text-orange-500" />
              <h3 className="font-semibold">收款方式</h3>
              <p className="text-sm text-gray-500">管理您的收款账户</p>
            </div>
          </Card>
        </Link>
      </div>

      {/* 操作指南 */}
      <Card className="p-6">
        <h3 className="font-semibold text-lg mb-4">快速开始</h3>
        <div className="space-y-3 text-sm">
          <div className="flex items-start space-x-3">
            <div className="w-6 h-6 rounded-full bg-blue-500 text-white flex items-center justify-center flex-shrink-0 mt-0.5">1</div>
            <div>
              <p className="font-medium">设置收款方式</p>
              <p className="text-gray-500">前往"收款方式"添加您的银行卡、支付宝或微信收款账户</p>
            </div>
          </div>
          <div className="flex items-start space-x-3">
            <div className="w-6 h-6 rounded-full bg-blue-500 text-white flex items-center justify-center flex-shrink-0 mt-0.5">2</div>
            <div>
              <p className="font-medium">充值USDT</p>
              <p className="text-gray-500">前往"资产管理"充值USDT到您的账户</p>
            </div>
          </div>
          <div className="flex items-start space-x-3">
            <div className="w-6 h-6 rounded-full bg-blue-500 text-white flex items-center justify-center flex-shrink-0 mt-0.5">3</div>
            <div>
              <p className="font-medium">创建挂单</p>
              <p className="text-gray-500">前往"挂单管理"创建买入或卖出挂单，设置价格和数量</p>
            </div>
          </div>
          <div className="flex items-start space-x-3">
            <div className="w-6 h-6 rounded-full bg-blue-500 text-white flex items-center justify-center flex-shrink-0 mt-0.5">4</div>
            <div>
              <p className="font-medium">处理订单</p>
              <p className="text-gray-500">当有用户下单后，及时在"订单管理"中处理订单</p>
            </div>
          </div>
        </div>
      </Card>
    </div>
  );
}
