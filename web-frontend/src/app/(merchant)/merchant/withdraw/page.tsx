'use client';

import { useState, useEffect } from 'react';
import { Card, Form, Input, Button, message, Statistic, Alert, Modal, Select, Radio } from 'antd';
import { useRouter } from 'next/navigation';
import axios from 'axios';

export default function MerchantWithdrawPage() {
  const router = useRouter();
  const [form] = Form.useForm();
  const [loading, setLoading] = useState(false);
  const [config, setConfig] = useState<any>(null);
  const [paymentMethods, setPaymentMethods] = useState<any[]>([]);
  const [countdown, setCountdown] = useState(0);
  const [fee, setFee] = useState(0);
  const [actualAmount, setActualAmount] = useState(0);

  useEffect(() => {
    loadConfig();
    loadPaymentMethods();
  }, []);

  useEffect(() => {
    if (countdown > 0) {
      const timer = setTimeout(() => setCountdown(countdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [countdown]);

  const loadConfig = async () => {
    try {
      const res = await axios.get('/api/merchant/withdrawal/config');
      if (res.data.code === 0) {
        setConfig(res.data.data);
      }
    } catch (error) {
      message.error('加载配置失败');
    }
  };

  const loadPaymentMethods = async () => {
    try {
      const res = await axios.get('/api/merchant/withdrawal/payment-methods');
      if (res.data.code === 0) {
        setPaymentMethods(res.data.data);
      }
    } catch (error) {
      message.error('加载收款方式失败');
    }
  };

  const handleAmountChange = async (e: any) => {
    const amount = parseFloat(e.target.value) || 0;
    
    if (amount > 0) {
      try {
        const res = await axios.post('/api/merchant/withdrawal/calculate-fee', { amount });
        if (res.data.code === 0) {
          setFee(res.data.data.fee);
          setActualAmount(res.data.data.actual_amount);
        }
      } catch (error) {
        console.error('计算手续费失败', error);
      }
    } else {
      setFee(0);
      setActualAmount(0);
    }
  };

  const handleSendSms = async () => {
    try {
      const res = await axios.post('/api/merchant/withdrawal/send-sms');
      if (res.data.code === 0) {
        message.success('验证码已发送');
        setCountdown(60);
      } else {
        message.error(res.data.message);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '发送失败');
    }
  };

  const handleSubmit = async (values: any) => {
    const selectedMethod = paymentMethods.find(m => m.id === values.payment_method_id);
    
    Modal.confirm({
      title: '确认提现',
      content: (
        <div>
          <p>收款方式：{selectedMethod?.type_text}</p>
          <p>收款账户：{selectedMethod?.account_number_masked}</p>
          <p>提现金额：¥{values.amount}</p>
          <p>手续费：¥{fee.toFixed(2)}</p>
          <p>到账金额：¥{actualAmount.toFixed(2)}</p>
        </div>
      ),
      onOk: async () => {
        setLoading(true);
        try {
          const res = await axios.post('/api/merchant/withdrawal/create', values);
          if (res.data.code === 0) {
            message.success('提现申请已提交');
            router.push('/merchant/withdraw/records');
          } else {
            message.error(res.data.message);
          }
        } catch (error: any) {
          message.error(error.response?.data?.message || '提交失败');
        } finally {
          setLoading(false);
        }
      },
    });
  };

  if (!config) {
    return <div>加载中...</div>;
  }

  if (!config.enabled) {
    return (
      <Card>
        <Alert message="提现功能暂未开放" type="warning" showIcon />
      </Card>
    );
  }

  return (
    <div className="max-w-2xl mx-auto p-6">
      <Card title="CNY 提现" className="mb-6">
        <div className="grid grid-cols-3 gap-4 mb-6">
          <Statistic
            title="可用余额"
            value={config.available_balance}
            prefix="¥"
            precision={2}
          />
          <Statistic
            title="冻结余额"
            value={config.frozen_balance}
            prefix="¥"
            precision={2}
          />
          <Statistic
            title="今日剩余额度"
            value={config.daily_remaining}
            prefix="¥"
            precision={2}
          />
        </div>

        {config.notice && (
          <Alert message={config.notice} type="info" showIcon className="mb-6" />
        )}

        {paymentMethods.length === 0 && (
          <Alert
            message="请先绑定收款方式"
            description="您还没有绑定收款账户，请先前往账户设置绑定银行卡、支付宝或微信"
            type="warning"
            showIcon
            className="mb-6"
          />
        )}

        <Form
          form={form}
          layout="vertical"
          onFinish={handleSubmit}
          autoComplete="off"
        >
          <Form.Item
            label="收款方式"
            name="payment_method_id"
            rules={[{ required: true, message: '请选择收款方式' }]}
          >
            <Select placeholder="请选择收款方式" size="large">
              {paymentMethods.map(method => (
                <Select.Option key={method.id} value={method.id}>
                  <div className="flex justify-between">
                    <span>{method.type_text}</span>
                    <span className="text-gray-500">{method.account_number_masked}</span>
                  </div>
                </Select.Option>
              ))}
            </Select>
          </Form.Item>

          <Form.Item
            label="提现金额"
            name="amount"
            rules={[
              { required: true, message: '请输入提现金额' },
              {
                type: 'number',
                min: config.min_amount,
                message: `最小提现金额为 ${config.min_amount} CNY`,
              },
              {
                validator: (_, value) => {
                  if (value > config.available_balance) {
                    return Promise.reject('余额不足');
                  }
                  return Promise.resolve();
                },
              },
            ]}
          >
            <Input
              type="text"
              inputMode="decimal"
              placeholder={`最小 ${config.min_amount} CNY`}
              onChange={handleAmountChange}
              prefix="¥"
              size="large"
            />
          </Form.Item>

          <div className="bg-gray-50 p-4 rounded mb-4">
            <div className="flex justify-between mb-2">
              <span>提现金额</span>
              <span>¥{form.getFieldValue('amount') || 0}</span>
            </div>
            <div className="flex justify-between mb-2">
              <span>手续费</span>
              <span className="text-orange-500">¥{fee.toFixed(2)}</span>
            </div>
            <div className="flex justify-between font-bold text-lg border-t pt-2">
              <span>到账金额</span>
              <span className="text-green-600">¥{actualAmount.toFixed(2)}</span>
            </div>
          </div>

          {config.fee_rules && (
            <Alert
              message="手续费说明"
              description={
                <ul className="list-disc pl-4 mt-2">
                  {config.fee_rules.map((rule: any, index: number) => (
                    <li key={index}>
                      {rule.min === 0 ? '≤' : '>'}{rule.min}
                      {rule.max !== null && rule.max < 999999999 ? ` - ${rule.max}` : '+'}元：
                      {rule.type === 'fixed' ? `固定${rule.value}元` : `${rule.value}%`}
                    </li>
                  ))}
                </ul>
              }
              type="info"
              className="mb-4"
            />
          )}

          <Form.Item
            label="交易密码"
            name="trade_password"
            rules={[
              { required: true, message: '请输入交易密码' },
              { len: 6, message: '交易密码必须为 6 位数字' },
            ]}
          >
            <Input.Password placeholder="请输入 6 位数字交易密码" maxLength={6} size="large" />
          </Form.Item>

          <Form.Item
            label="短信验证码"
            name="sms_code"
            rules={[
              { required: true, message: '请输入短信验证码' },
              { len: 6, message: '验证码必须为 6 位数字' },
            ]}
          >
            <div className="flex gap-2">
              <Input placeholder="请输入验证码" maxLength={6} size="large" />
              <Button
                onClick={handleSendSms}
                disabled={countdown > 0}
                size="large"
              >
                {countdown > 0 ? `${countdown}秒后重试` : '获取验证码'}
              </Button>
            </div>
          </Form.Item>

          <Form.Item>
            <Button
              type="primary"
              htmlType="submit"
              loading={loading}
              block
              size="large"
              disabled={paymentMethods.length === 0}
            >
              提交提现申请
            </Button>
          </Form.Item>
        </Form>
      </Card>
    </div>
  );
}
