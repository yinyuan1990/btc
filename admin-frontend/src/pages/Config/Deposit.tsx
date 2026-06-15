import { useEffect } from 'react';
import { Card, Form, InputNumber, Switch, Button, message, Spin, Descriptions, Tag } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getDepositConfig, updateDepositConfig } from '@/api/config';

export default function DepositConfig() {
  const [form] = Form.useForm();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['deposit-config'],
    queryFn: getDepositConfig,
  });

  const configValue = data?.data?.value || data?.data || {};

  useEffect(() => {
    if (configValue && Object.keys(configValue).length > 0) {
      form.setFieldsValue(configValue);
    }
  }, [configValue, form]);

  const updateMutation = useMutation({
    mutationFn: updateDepositConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['deposit-config'] });
    },
  });

  const handleSubmit = (values: any) => {
    updateMutation.mutate({ value: values });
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
    <Card title="当前保证金配置" style={{ marginBottom: 16 }}>
      <Descriptions column={3} bordered size="small">
        <Descriptions.Item label="最低保证金(USDT)">
          <Tag color="blue" style={{ fontSize: 14 }}>{configValue.min_deposit ?? '-'}</Tag>
        </Descriptions.Item>
        <Descriptions.Item label="冻结比例(%)">
          <Tag color="orange" style={{ fontSize: 14 }}>{configValue.freeze_ratio ?? '-'}%</Tag>
        </Descriptions.Item>
        <Descriptions.Item label="最低冻结(USDT)">{configValue.min_freeze ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="退还审核(天)">{configValue.refund_days ?? '-'}</Descriptions.Item>
        <Descriptions.Item label="退还手续费(%)">{configValue.refund_fee ?? '-'}%</Descriptions.Item>
        <Descriptions.Item label="更新时间">{data?.data?.updated_at || '-'}</Descriptions.Item>
      </Descriptions>
    </Card>
    <Card title="修改保证金配置">
      <Form
        form={form}
        layout="vertical"
        onFinish={handleSubmit}
        style={{ maxWidth: 600 }}
      >
        <Form.Item
          label="最低保证金金额（USDT）"
          name="min_deposit"
          rules={[{ required: true, message: '请输入最低保证金金额' }]}
        >
          <InputNumber
            min={0}
            style={{ width: '100%' }}
            placeholder="请输入最低保证金金额"
          />
        </Form.Item>

        <Form.Item
          label="每笔订单冻结比例（%）"
          name="freeze_ratio"
          rules={[{ required: true, message: '请输入冻结比例' }]}
        >
          <InputNumber
            min={0}
            max={100}
            style={{ width: '100%' }}
            placeholder="请输入冻结比例"
          />
        </Form.Item>

        <Form.Item
          label="最低冻结金额（USDT）"
          name="min_freeze"
          rules={[{ required: true, message: '请输入最低冻结金额' }]}
        >
          <InputNumber
            min={0}
            style={{ width: '100%' }}
            placeholder="请输入最低冻结金额"
          />
        </Form.Item>

        <Form.Item
          label="退还申请审核时间（天）"
          name="refund_days"
          rules={[{ required: true, message: '请输入审核时间' }]}
        >
          <InputNumber
            min={1}
            style={{ width: '100%' }}
            placeholder="请输入审核时间"
          />
        </Form.Item>

        <Form.Item
          label="退还手续费（%）"
          name="refund_fee"
          rules={[{ required: true, message: '请输入退还手续费' }]}
        >
          <InputNumber
            min={0}
            max={100}
            style={{ width: '100%' }}
            placeholder="请输入退还手续费"
          />
        </Form.Item>

        <Form.Item
          label="保证金不足自动下架广告"
          name="auto_offline"
          valuePropName="checked"
        >
          <Switch />
        </Form.Item>

        <Form.Item
          label="保证金不足禁止接单"
          name="forbid_order"
          valuePropName="checked"
        >
          <Switch />
        </Form.Item>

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
