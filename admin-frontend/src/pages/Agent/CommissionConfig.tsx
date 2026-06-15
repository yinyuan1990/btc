import { useState, useEffect } from 'react';
import { Card, Form, InputNumber, Select, Button, message } from 'antd';
import { getCommissionConfig, updateCommissionConfig } from '../../api/agent';

const { Option } = Select;

export default function CommissionConfig() {
  const [form] = Form.useForm();
  const [loading, setLoading] = useState(false);
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    fetchConfig();
  }, []);

  const fetchConfig = async () => {
    setLoading(true);
    try {
      const res = await getCommissionConfig();
      if (res.code === 0) {
        form.setFieldsValue(res.data);
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '获取配置失败');
    } finally {
      setLoading(false);
    }
  };

  const handleSubmit = async (values: any) => {
    setSubmitting(true);
    try {
      const res = await updateCommissionConfig(values);
      if (res.code === 0) {
        message.success('配置更新成功');
        fetchConfig();
      }
    } catch (error: any) {
      message.error(error.response?.data?.message || '更新配置失败');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Card title="代理佣金配置" loading={loading}>
      <Form
        form={form}
        layout="vertical"
        onFinish={handleSubmit}
        style={{ maxWidth: 600 }}
      >
        <Form.Item
          label="佣金比例"
          name="commission_rate"
          rules={[{ required: true, message: '请输入佣金比例' }]}
          extra="代理从下级交易中获得的佣金比例"
        >
          <InputNumber
            min={0}
            max={1}
            step={0.01}
            style={{ width: '100%' }}
            formatter={(value) => `${(Number(value) * 100).toFixed(2)}%`}
            parser={(value) => Number(value?.replace('%', '')) / 100}
          />
        </Form.Item>

        <Form.Item
          label="结算周期"
          name="settlement_cycle"
          rules={[{ required: true, message: '请选择结算周期' }]}
        >
          <Select>
            <Option value="daily">每日结算</Option>
            <Option value="weekly">每周结算</Option>
            <Option value="monthly">每月结算</Option>
          </Select>
        </Form.Item>

        <Form.Item
          label="最低提现金额"
          name="min_withdrawal_amount"
          rules={[{ required: true, message: '请输入最低提现金额' }]}
        >
          <InputNumber
            min={0}
            style={{ width: '100%' }}
            prefix="¥"
          />
        </Form.Item>

        <Form.Item>
          <Button type="primary" htmlType="submit" loading={submitting}>
            保存配置
          </Button>
        </Form.Item>
      </Form>
    </Card>
  );
}
