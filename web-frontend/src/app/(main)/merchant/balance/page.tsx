'use client';

import { useState, useEffect } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useToast } from '@/components/ui/use-toast';
import { Wallet, Lock, TrendingUp, ArrowUpCircle, ArrowDownCircle, RefreshCw } from 'lucide-react';
import { formatAmount } from '@/lib/utils';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { useRouter } from 'next/navigation';
import api from '@/lib/api';

interface ContractBalance {
  total_balance: number;
  locked_balance: number;
  available_balance: number;
  can_withdraw: boolean;
  wallet_address: string;
}

export default function MerchantBalancePage() {
  const { toast } = useToast();
  const router = useRouter();
  const [balance, setBalance] = useState<ContractBalance | null>(null);
  const [loading, setLoading] = useState(true);
  const [syncing, setSyncing] = useState(false);

  // 获取余额
  const fetchBalance = async () => {
    try {
      setLoading(true);
      const response = await api.get('/api/otc/merchant/balance');
      setBalance(response.data.data);
    } catch (error: any) {
      toast({
        title: '获取余额失败',
        description: error?.response?.data?.message || '请稍后重试',
        variant: 'destructive',
      });
    } finally {
      setLoading(false);
    }
  };

  // 同步余额
  const syncBalance = async () => {
    try {
      setSyncing(true);
      await api.post('/api/otc/merchant/sync-balance');
      await fetchBalance();
      toast({
        title: '同步成功',
        description: '余额已更新',
      });
    } catch (error: any) {
      toast({
        title: '同步失败',
        description: error?.response?.data?.message || '请稍后重试',
        variant: 'destructive',
      });
    } finally {
      setSyncing(false);
    }
  };

  useEffect(() => {
    fetchBalance();
  }, []);

  return (
    <div className="container mx-auto px-4 py-6 max-w-4xl">
      <div className="flex items-center justify-between mb-6">
        <h1 className="text-2xl font-bold">合约余额管理</h1>
        <Button
          variant="outline"
          size="sm"
          onClick={syncBalance}
          disabled={syncing}
        >
          <RefreshCw className={`h-4 w-4 mr-2 ${syncing ? 'animate-spin' : ''}`} />
          {syncing ? '同步中...' : '同步余额'}
        </Button>
      </div>

      {/* 余额概览 */}
      <Card className="p-6 mb-6 bg-gradient-to-br from-blue-50 to-indigo-50">
        {loading ? (
          <Skeleton className="h-32 w-full" />
        ) : balance ? (
          <>
            <div className="flex items-center gap-3 mb-6">
              <div className="h-12 w-12 rounded-full bg-blue-500 flex items-center justify-center">
                <Wallet className="h-6 w-6 text-white" />
              </div>
              <div>
                <div className="text-sm text-gray-600">合约托管总额</div>
                <div className="text-3xl font-bold text-blue-600">
                  {formatAmount(balance.total_balance.toString())} USDT
                </div>
              </div>
            </div>

            <div className="grid grid-cols-2 gap-4">
              <div className="flex items-center gap-3 p-4 bg-white rounded-lg">
                <div className="h-10 w-10 rounded-full bg-green-100 flex items-center justify-center">
                  <TrendingUp className="h-5 w-5 text-green-600" />
                </div>
                <div>
                  <div className="text-sm text-gray-600">可用余额</div>
                  <div className="text-lg font-semibold text-green-600">
                    {formatAmount(balance.available_balance.toString())} USDT
                  </div>
                </div>
              </div>

              <div className="flex items-center gap-3 p-4 bg-white rounded-lg">
                <div className="h-10 w-10 rounded-full bg-yellow-100 flex items-center justify-center">
                  <Lock className="h-5 w-5 text-yellow-600" />
                </div>
                <div>
                  <div className="text-sm text-gray-600">锁定余额</div>
                  <div className="text-lg font-semibold text-yellow-600">
                    {formatAmount(balance.locked_balance.toString())} USDT
                  </div>
                </div>
              </div>
            </div>

            {balance.wallet_address && (
              <div className="mt-4 p-3 bg-white rounded-lg">
                <div className="text-sm text-gray-600 mb-1">钱包地址</div>
                <div className="text-xs font-mono break-all">{balance.wallet_address}</div>
              </div>
            )}
          </>
        ) : (
          <div className="text-center py-8 text-gray-500">
            暂无余额信息
          </div>
        )}
      </Card>

      {/* 操作按钮 */}
      <div className="grid grid-cols-2 gap-4 mb-6">
        <Button
          size="lg"
          onClick={() => router.push('/merchant/contract-deposit')}
          className="h-20"
        >
          <ArrowUpCircle className="h-5 w-5 mr-2" />
          充值到合约
        </Button>
        <Button
          size="lg"
          variant="outline"
          onClick={() => router.push('/merchant/contract-withdraw')}
          className="h-20"
          disabled={!balance?.can_withdraw}
        >
          <ArrowDownCircle className="h-5 w-5 mr-2" />
          从合约提现
        </Button>
      </div>

      {/* 说明信息 */}
      <Card className="p-6">
        <h3 className="font-semibold mb-4">智能合约托管说明</h3>
        <div className="space-y-3 text-sm text-gray-600">
          <Alert>
            <AlertDescription>
              <p className="mb-2">🔐 <strong>什么是智能合约托管？</strong></p>
              <p>您的USDT存储在TRON智能合约中，平台无法挪用，只有您自己可以提现。</p>
            </AlertDescription>
          </Alert>

          <Alert>
            <AlertDescription>
              <p className="mb-2">💡 <strong>余额说明</strong></p>
              <ul className="list-disc list-inside space-y-1">
                <li><strong>总余额：</strong>您在合约中托管的USDT总额</li>
                <li><strong>可用余额：</strong>可以用于挂单或提现的USDT</li>
                <li><strong>锁定余额：</strong>订单进行中锁定的USDT</li>
              </ul>
            </AlertDescription>
          </Alert>

          <Alert>
            <AlertDescription>
              <p className="mb-2">✅ <strong>核心优势</strong></p>
              <ul className="list-disc list-inside space-y-1">
                <li>资金在智能合约中，平台无法挪用</li>
                <li>您随时可以提现，无需平台审核</li>
                <li>提现15-30秒到账，速度快</li>
                <li>代码公开透明，可审计</li>
              </ul>
            </AlertDescription>
          </Alert>

          <Alert>
            <AlertDescription>
              <p className="mb-2">⚠️ <strong>注意事项</strong></p>
              <ul className="list-disc list-inside space-y-1">
                <li>充值和提现需要连接TronLink钱包</li>
                <li>提现需要支付少量TRX能量费（约5-15 TRX）</li>
                <li>锁定余额（订单中）无法提现</li>
                <li>请确保钱包地址正确，转错无法找回</li>
              </ul>
            </AlertDescription>
          </Alert>
        </div>
      </Card>
    </div>
  );
}
