'use client';

import { useState, useEffect } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useToast } from '@/components/ui/use-toast';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Wallet, ArrowLeft, CheckCircle2, AlertCircle } from 'lucide-react';
import { useRouter } from 'next/navigation';

// 声明TronWeb类型
declare global {
  interface Window {
    tronWeb: any;
  }
}

// 从环境变量获取合约地址
const ESCROW_CONTRACT_ADDRESS = process.env.NEXT_PUBLIC_TRON_ESCROW_ADDRESS || 'TVNiwejQLjUz1XhQf7nMPUz5FZmqBAd9TN';
const USDT_CONTRACT_ADDRESS = process.env.NEXT_PUBLIC_TRON_USDT_ADDRESS || 'TG3XXyExBkPp9nzdajDZsozEu4BkaSJozs'; // 测试网USDT

export default function ContractDepositPage() {
  const { toast } = useToast();
  const router = useRouter();
  
  const [amount, setAmount] = useState('');
  const [walletConnected, setWalletConnected] = useState(false);
  const [walletAddress, setWalletAddress] = useState('');
  const [usdtBalance, setUsdtBalance] = useState('0');
  const [trxBalance, setTrxBalance] = useState('0');
  const [loading, setLoading] = useState(false);
  const [step, setStep] = useState<'input' | 'approve' | 'deposit' | 'success'>('input');

  // 检查钱包连接
  useEffect(() => {
    checkWalletConnection();
  }, []);

  const checkWalletConnection = async () => {
    if (typeof window.tronWeb !== 'undefined' && window.tronWeb.ready) {
      try {
        const address = window.tronWeb.defaultAddress.base58;
        if (address) {
          setWalletConnected(true);
          setWalletAddress(address);
          await getBalances(address);
        }
      } catch (error) {
        console.error('检查钱包连接失败:', error);
      }
    }
  };

  // 连接钱包
  const connectWallet = async () => {
    if (typeof window.tronWeb === 'undefined') {
      toast({
        title: '未检测到钱包',
        description: '请安装 TronLink 钱包',
        variant: 'destructive',
      });
      // 打开TronLink下载页面
      window.open('https://www.tronlink.org/', '_blank');
      return;
    }

    if (!window.tronWeb.ready) {
      toast({
        title: '请解锁钱包',
        description: '请先解锁 TronLink 钱包',
        variant: 'destructive',
      });
      return;
    }

    try {
      const address = window.tronWeb.defaultAddress.base58;
      setWalletConnected(true);
      setWalletAddress(address);
      await getBalances(address);
      
      toast({
        title: '连接成功',
        description: '钱包已连接',
      });
    } catch (error: any) {
      toast({
        title: '连接失败',
        description: error.message || '请稍后重试',
        variant: 'destructive',
      });
    }
  };

  // 获取余额
  const getBalances = async (address: string) => {
    try {
      const tronWeb = window.tronWeb;
      
      // 获取TRX余额
      const trxBalanceInSun = await tronWeb.trx.getBalance(address);
      setTrxBalance((trxBalanceInSun / 1000000).toFixed(2));
      
      // 获取USDT余额
      const usdtContract = await tronWeb.contract().at(USDT_CONTRACT_ADDRESS);
      const usdtBalanceInSun = await usdtContract.balanceOf(address).call();
      // TRON USDT是6位精度
      setUsdtBalance((usdtBalanceInSun.toNumber() / 1000000).toFixed(2));
    } catch (error) {
      console.error('获取余额失败:', error);
    }
  };

  // 充值流程
  const handleDeposit = async () => {
    if (!amount || parseFloat(amount) <= 0) {
      toast({
        title: '请输入金额',
        description: '充值金额必须大于0',
        variant: 'destructive',
      });
      return;
    }

    if (parseFloat(amount) > parseFloat(usdtBalance)) {
      toast({
        title: '余额不足',
        description: `您的USDT余额不足，当前余额: ${usdtBalance} USDT`,
        variant: 'destructive',
      });
      return;
    }

    if (parseFloat(trxBalance) < 10) {
      toast({
        title: 'TRX余额不足',
        description: '请确保钱包中有至少10 TRX用于支付手续费',
        variant: 'destructive',
      });
      return;
    }

    if (!ESCROW_CONTRACT_ADDRESS) {
      toast({
        title: '配置错误',
        description: '托管合约地址未配置，请联系管理员',
        variant: 'destructive',
      });
      return;
    }

    setLoading(true);

    try {
      const tronWeb = window.tronWeb;
      // TRON USDT是6位精度
      const amountInSun = Math.floor(parseFloat(amount) * 1000000);

      // 步骤1：授权
      setStep('approve');
      const usdtContract = await tronWeb.contract().at(USDT_CONTRACT_ADDRESS);
      
      // 检查当前授权额度
      const currentAllowance = await usdtContract.allowance(
        walletAddress,
        ESCROW_CONTRACT_ADDRESS
      ).call();
      
      if (currentAllowance.toNumber() < amountInSun) {
        toast({
          title: '请授权',
          description: '正在请求授权，请在TronLink中确认...',
        });
        
        // 授权2倍金额，避免频繁授权
        const approveResult = await usdtContract.approve(
          ESCROW_CONTRACT_ADDRESS,
          amountInSun * 2
        ).send({
          feeLimit: 100000000, // 100 TRX
        });
        
        if (!approveResult) {
          throw new Error('授权失败');
        }
        
        // 等待交易确认
        await new Promise(resolve => setTimeout(resolve, 3000));
        
        toast({
          title: '授权成功',
          description: '开始充值...',
        });
      }

      // 步骤2：充值
      setStep('deposit');
      const escrowContract = await tronWeb.contract().at(ESCROW_CONTRACT_ADDRESS);
      
      toast({
        title: '请确认交易',
        description: '请在TronLink中确认充值交易...',
      });
      
      const depositResult = await escrowContract.depositUSDT(amountInSun).send({
        feeLimit: 100000000, // 100 TRX
      });
      
      if (!depositResult) {
        throw new Error('充值失败');
      }
      
      toast({
        title: '交易已提交',
        description: '等待区块链确认...',
      });
      
      // 等待确认
      await new Promise(resolve => setTimeout(resolve, 5000));

      // 步骤3：成功
      setStep('success');
      
      toast({
        title: '充值成功！',
        description: `已充值 ${amount} USDT 到智能合约`,
      });

      // 刷新余额
      await getBalances(walletAddress);

    } catch (error: any) {
      console.error('充值失败:', error);
      
      let errorMessage = '请稍后重试';
      
      if (error.message?.includes('Confirmation declined')) {
        errorMessage = '您取消了交易';
      } else if (error.message?.includes('balance')) {
        errorMessage = '余额不足或TRX不足';
      } else if (error.message) {
        errorMessage = error.message;
      }
      
      toast({
        title: '充值失败',
        description: errorMessage,
        variant: 'destructive',
      });
      
      setStep('input');
    } finally {
      setLoading(false);
    }
  };

  // 全部充值
  const handleDepositAll = () => {
    setAmount(usdtBalance);
  };

  // 返回余额页面
  const goBack = () => {
    router.push('/merchant/balance');
  };

  return (
    <div className="container mx-auto px-4 py-6 max-w-2xl">
      <Button
        variant="ghost"
        size="sm"
        onClick={goBack}
        className="mb-4"
      >
        <ArrowLeft className="h-4 w-4 mr-2" />
        返回
      </Button>

      <h1 className="text-2xl font-bold mb-6">充值到智能合约</h1>

      {/* 成功页面 */}
      {step === 'success' ? (
        <Card className="p-8 text-center">
          <div className="flex justify-center mb-4">
            <div className="h-16 w-16 rounded-full bg-green-100 flex items-center justify-center">
              <CheckCircle2 className="h-10 w-10 text-green-600" />
            </div>
          </div>
          <h2 className="text-2xl font-bold mb-2">充值成功！</h2>
          <p className="text-gray-600 mb-6">
            已充值 <span className="font-semibold text-green-600">{amount} USDT</span> 到智能合约
          </p>
          <div className="space-y-3">
            <Button
              size="lg"
              className="w-full"
              onClick={goBack}
            >
              返回余额页面
            </Button>
            <Button
              size="lg"
              variant="outline"
              className="w-full"
              onClick={() => {
                setStep('input');
                setAmount('');
              }}
            >
              继续充值
            </Button>
          </div>
        </Card>
      ) : (
        <>
          {/* 钱包连接 */}
          {!walletConnected ? (
            <Card className="p-8 text-center">
              <div className="flex justify-center mb-4">
                <div className="h-16 w-16 rounded-full bg-blue-100 flex items-center justify-center">
                  <Wallet className="h-10 w-10 text-blue-600" />
                </div>
              </div>
              <h2 className="text-xl font-bold mb-2">连接钱包</h2>
              <p className="text-gray-600 mb-6">
                请先连接您的 TronLink 钱包
              </p>
              <Button
                size="lg"
                onClick={connectWallet}
                className="w-full"
              >
                连接 TronLink
              </Button>
            </Card>
          ) : (
            <>
              {/* 钱包信息 */}
              <Card className="p-4 mb-6">
                <div className="flex items-center justify-between">
                  <div>
                    <div className="text-sm text-gray-600">钱包地址</div>
                    <div className="text-xs font-mono">{walletAddress.slice(0, 10)}...{walletAddress.slice(-8)}</div>
                  </div>
                  <div className="text-right">
                    <div className="text-sm text-gray-600">USDT余额</div>
                    <div className="text-lg font-semibold">{parseFloat(usdtBalance).toFixed(2)} USDT</div>
                  </div>
                </div>
              </Card>

              {/* 充值表单 */}
              <Card className="p-6 mb-6">
                <div className="space-y-4">
                  <div>
                    <Label htmlFor="amount">充值金额 (USDT)</Label>
                    <div className="flex gap-2 mt-2">
                      <Input
                        id="amount"
                        type="text"
                        inputMode="decimal"
                        placeholder="请输入充值金额"
                        value={amount}
                        onChange={(e) => {
                          const v = e.target.value;
                          if (v === '' || /^\d*\.?\d*$/.test(v)) setAmount(v);
                        }}
                        disabled={loading}
                      />
                      <Button
                        variant="outline"
                        onClick={handleDepositAll}
                        disabled={loading}
                      >
                        全部
                      </Button>
                    </div>
                    <p className="text-sm text-gray-500 mt-1">
                      可用: {parseFloat(usdtBalance).toFixed(2)} USDT
                    </p>
                  </div>

                  {/* 进度提示 */}
                  {loading && (
                    <Alert>
                      <AlertCircle className="h-4 w-4" />
                      <AlertDescription>
                        {step === 'approve' && '正在授权，请在钱包中确认...'}
                        {step === 'deposit' && '正在充值，请在钱包中确认...'}
                      </AlertDescription>
                    </Alert>
                  )}

                  <Button
                    size="lg"
                    className="w-full"
                    onClick={handleDeposit}
                    disabled={loading || !amount || parseFloat(amount) <= 0}
                  >
                    {loading ? '处理中...' : '立即充值'}
                  </Button>
                </div>
              </Card>

              {/* 说明信息 */}
              <Card className="p-6">
                <h3 className="font-semibold mb-3">充值说明</h3>
                <div className="space-y-2 text-sm text-gray-600">
                  <Alert>
                    <AlertDescription>
                      <p className="mb-2">📝 <strong>充值流程</strong></p>
                      <ol className="list-decimal list-inside space-y-1">
                        <li>输入充值金额</li>
                        <li>授权合约使用USDT（首次需要）</li>
                        <li>确认充值交易</li>
                        <li>等待区块链确认（约15-30秒）</li>
                        <li>充值完成</li>
                      </ol>
                    </AlertDescription>
                  </Alert>

                  <Alert>
                    <AlertDescription>
                      <p className="mb-2">💰 <strong>费用说明</strong></p>
                      <ul className="list-disc list-inside space-y-1">
                        <li>充值不收取手续费</li>
                        <li>需要支付少量TRX作为能量费（约5-15 TRX）</li>
                        <li>能量费由TRON网络收取，不是平台收取</li>
                      </ul>
                    </AlertDescription>
                  </Alert>

                  <Alert>
                    <AlertDescription>
                      <p className="mb-2">⚠️ <strong>注意事项</strong></p>
                      <ul className="list-disc list-inside space-y-1">
                        <li>请确保钱包中有足够的TRX支付能量费</li>
                        <li>充值后USDT存储在智能合约中</li>
                        <li>平台无法挪用您的资金</li>
                        <li>您可以随时提现</li>
                      </ul>
                    </AlertDescription>
                  </Alert>
                </div>
              </Card>
            </>
          )}
        </>
      )}
    </div>
  );
}
