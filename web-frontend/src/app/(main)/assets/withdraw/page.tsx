'use client';

import { useState, useEffect } from 'react';
import { Card, Form, Input, Button, message, Statistic, Alert, Modal } from 'antd';
import { useRouter } from 'next/navigation';
import axios from 'axios';

export default function WithdrawPage() {
  const router = useRouter();
  const [form] = Form.useForm();
  const [loading, setLoading] = useState(false);
  const [config, setConfig] = useState<any>(null);
  const [countdown, setCountdown] = useState(0);
  const [estimatedFee, setEstimatedFee] = useState(0);

  useEffect(() => {
    loadConfig();
  }, []);

  useEffect(() => {
    if (countdown > 0) {
      const timer = setTimeout(() => setCountdown(countdown - 1), 1000);
      return () => clearTimeout(timer);
    }
  }, [countdown]);

  const loadConfig = async () => {
    try {
      const res = await axios.get('/api/withdrawal/config');
      if (res.data.code === 0) {
        setConfig(res.data.data);
        setEstimatedFee(res.data.data.estimated_gas_fee);
      }
    } catch (error) {
      message.error('加载配置失败');
    }
  };

  const handleAmountChange = (e: any) => {
    const amount = parseFloat(e.target.value) || 0;
    const total = amount + estimatedFee;
    form.setFieldsValue({ total_amount: total.toFixed(8) });
  };

  const handleSendSms = async () => {
    try {
      const res = await axios.post('/api/withdrawal/send-sms');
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
    Modal.confirm({
      title: '确认提币',
      content: (
        <div>
          <p>提币地址：{values.address}</p>
          <p>提币数量：{values.amount} USDT</p>
          <p>Gas 费：{estimatedFee} USDT</p>
          <p>总扣减：{(parseFloat(values.amount) + estimatedFee).toFixed(8)} USDT</p>
        </div>
      ),
      onOk: async () => {
        setLoading(true);
        try {
          const res = await axios.post('/api/withdrawal/create', values);
          if (res.data.code === 0) {
            message.success('提币申请已提交');
            router.push('/assets/withdraw/records');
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
        <Alert message="提币功能暂未开放" type="warning" showIcon />
      </Card>
    );
  }

  return (
    <div className="max-w-2xl mx-auto p-6">
      <Card title="USDT 提币" className="mb-6">
        <div className="grid grid-cols-3 gap-4 mb-6">
          <Statistic
            title="可用余额"
            value={config.available_balance}
            suffix="USDT"
            precision={8}
          />
          <Statistic
            title="冻结余额"
            value={config.frozen_balance}
            suffix="USDT"
            precision={8}
          />
          <Statistic
            title="今日剩余额度"
            value={config.daily_remaining}
            suffix="USDT"
            precision={2}
          />
        </div>

        {config.notice && (
          <Alert message={config.notice} type="info" showIcon className="mb-6" />
        )}

        <Form
          form={form}
          layout="vertical"
          onFinish={handleSubmit}
          autoComplete="off"
        >
          <Form.Item
            label="提币地址"
            name="address"
            rules={[
              { required: true, message: '请输入提币地址' },
              {
                pattern: /^T[1-9A-HJ-NP-Za-km-z]{33}$/,
                message: '请输入正确的 TRC20-USDT 地址（T开头，34位）',
              },
            ]}
          >
            <Input placeholder="T开头的34位TRON地址" />
          </Form.Item>

          <Form.Item
            label="提币数量"
            name="amount"
            rules={[
              { required: true, message: '请输入提币数量' },
              {
                type: 'number',
                min: config.min_amount,
                message: `最小提币数量为 ${config.min_amount} USDT`,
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
              placeholder={`最小 ${config.min_amount} USDT`}
              onChange={handleAmountChange}
              suffix="USDT"
            />
          </Form.Item>

          <div className="bg-gray-50 p-4 rounded mb-4">
            <div className="flex justify-between mb-2">
              <span>提币数量</span>
              <span>{form.getFieldValue('amount') || 0} USDT</span>
            </div>
            <div className="flex justify-between mb-2">
              <span>预估 Gas 费</span>
              <span className="text-orange-500">
                {estimatedFee} USDT
                <span className="text-xs text-gray-400 ml-2">
                  ({config.gas_fee_min}-{config.gas_fee_max} USDT)
                </span>
              </span>
            </div>
            <div className="flex justify-between font-bold text-lg border-t pt-2">
              <span>总扣减金额</span>
              <span className="text-red-500">
                {((parseFloat(form.getFieldValue('amount')) || 0) + estimatedFee).toFixed(8)} USDT
              </span>
            </div>
          </div>

          <Form.Item
            label="交易密码"
            name="trade_password"
            rules={[
              { required: true, message: '请输入交易密码' },
              { len: 6, message: '交易密码必须为 6 位数字' },
            ]}
          >
            <Input.Password placeholder="请输入 6 位数字交易密码" maxLength={6} />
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
              <Input placeholder="请输入验证码" maxLength={6} />
              <Button
                onClick={handleSendSms}
                disabled={countdown > 0}
              >
                {countdown > 0 ? `${countdown}秒后重试` : '获取验证码'}
              </Button>
            </div>
          </Form.Item>

          <Form.Item>
            <Button type="primary" htmlType="submit" loading={loading} block size="large">
              提交提币申请
            </Button>
          </Form.Item>
        </Form>
      </Card>
    </div>
  );
}
