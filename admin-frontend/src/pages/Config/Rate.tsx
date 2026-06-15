import { useEffect } from 'react';
import { Card, Form, Input, InputNumber, Button, message, Spin, Space, Descriptions, Tag } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getRateConfig, updateRateConfig, testRateConnection } from '@/api/config';

export default function RateConfig() {
  const [form] = Form.useForm();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['rate-config'],
    queryFn: getRateConfig,
  });

  const configValue = data?.data?.value || data?.data || {};

  useEffect(() => {
    if (configValue && Object.keys(configValue).length > 0) {
      form.setFieldsValue(configValue);
    }
  }, [configValue, form]);

  const updateMutation = useMutation({
    mutationFn: updateRateConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['rate-config'] });
    },
  });

  const testMutation = useMutation({
    mutationFn: testRateConnection,
    onSuccess: (res: any) => {
      const d = res?.data;
      if (d?.connected) {
        message.success(`连接成功！当前汇率：${d.current_rate}`);
      } else {
        message.error('连接失败');
      }
    },
  });

  const handleSubmit = (values: any) => {
    updateMutation.mutate({ value: values });
  };

  const handleTest = () => {
    testMutation.mutate();
  };

  if (isLoading) {
    return (
      <div style={{ textAlign: 'center', padding: 50 }}>
        <Spin size="large" />
      </div>
    );
  }

  return (
    <div>
    <Card title="当前汇率配置" style={{ marginBottom: 16 }}>
      <Descriptions column={3} bordered size="small">
        <Descriptions.Item label="手动汇率">
          <Tag color="blue" style={{ fontSize: 14 }}>{configValue.manual_rate ?? '-'}</Tag>
        </Descriptions.Item>
        <Descriptions.Item label="更新间隔(秒)">{configValue.update_interval ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="更新时间">{data?.data?.updated_at || '-'}</Descriptions.Item>
      </Descriptions>
    </Card>
    <Card title="修改汇率配置">
      <Form
        form={form}
        layout="vertical"
        onFinish={handleSubmit}
        style={{ maxWidth: 600 }}
      >
        <Form.Item
          label="OKX API Key"
          name="okx_api_key"
          rules={[{ required: true, message: '请输入API Key' }]}
        >
          <Input.Password placeholder="请输入API Key" />
        </Form.Item>

        <Form.Item
          label="OKX Secret Key"
          name="okx_secret_key"
          rules={[{ required: true, message: '请输入Secret Key' }]}
        >
          <Input.Password placeholder="请输入Secret Key" />
        </Form.Item>

        <Form.Item>
          <Button onClick={handleTest} loading={testMutation.isPending}>
            测试连接
          </Button>
        </Form.Item>

        <Form.Item
          label="买入汇率上浮（%）"
          name="buy_markup"
          rules={[{ required: true, message: '请输入买入上浮比例' }]}
        >
          <InputNumber
            min={0}
            max={100}
            style={{ width: '100%' }}
            placeholder="请输入买入上浮比例"
          />
        </Form.Item>

        <Form.Item
          label="卖出汇率上浮（%）"
          name="sell_markup"
          rules={[{ required: true, message: '请输入卖出上浮比例' }]}
        >
          <InputNumber
            min={0}
            max={100}
            style={{ width: '100%' }}
            placeholder="请输入卖出上浮比例"
          />
        </Form.Item>

        <Form.Item
          label="汇率更新频率（分钟）"
          name="update_interval"
          rules={[{ required: true, message: '请输入更新频率' }]}
        >
          <InputNumber
            min={1}
            style={{ width: '100%' }}
            placeholder="请输入更新频率"
          />
        </Form.Item>

        {data?.data?.current_rate && (
          <Form.Item label="当前汇率">
            <div>
              <p>USDT/CNY: {data.data.current_rate}</p>
              <p style={{ color: '#999', fontSize: 12 }}>
                最后更新：{data.data.last_update_time}
              </p>
            </div>
          </Form.Item>
        )}

        <Form.Item>
          <Button type="primary" htmlType="submit" loading={updateMutation.isPending}>
            保存配置
          </Button>
        </Form.Item>
      </Form>
    </Card>
    </div>
  );
}
