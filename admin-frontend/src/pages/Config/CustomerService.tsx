import { useEffect } from 'react';
import { Card, Form, InputNumber, Button, message, Spin, Descriptions, Tag, Alert } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getCustomerServiceConfig, updateCustomerServiceConfig } from '@/api/config';

export default function CustomerServiceConfig() {
  const [form] = Form.useForm();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['customer-service-config'],
    queryFn: getCustomerServiceConfig,
  });

  const configValue = data?.data?.value || data?.data || {};

  useEffect(() => {
    if (configValue && Object.keys(configValue).length > 0) {
      form.setFieldsValue(configValue);
    }
  }, [configValue, form]);

  const updateMutation = useMutation({
    mutationFn: updateCustomerServiceConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['customer-service-config'] });
    },
    onError: (err: any) => {
      message.error(err?.message || '保存失败');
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
      <Card title="当前客服配置" style={{ marginBottom: 16 }}>
        <Descriptions column={2} bordered size="small">
          <Descriptions.Item label="聊天记录保留天数">
            <Tag color="blue" style={{ fontSize: 14 }}>{configValue.chat_retention_days ?? 90} 天</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="更新时间">
            {data?.data?.updated_at || '-'}
          </Descriptions.Item>
        </Descriptions>
      </Card>

      <Alert
        type="info"
        showIcon
        style={{ marginBottom: 16 }}
        message="系统每天凌晨3点自动清理超过保留天数的客服聊天记录。修改后次日生效。"
      />

      <Card title="修改客服配置">
        <Form
          form={form}
          layout="vertical"
          onFinish={handleSubmit}
          style={{ maxWidth: 600 }}
        >
          <Form.Item
            label="聊天记录保留天数"
            name="chat_retention_days"
            rules={[{ required: true, message: '请输入保留天数' }]}
            extra="超过此天数的客服聊天记录将被自动删除。设为0表示不自动清理。"
          >
            <InputNumber
              min={0}
              max={3650}
              style={{ width: '100%' }}
              placeholder="如: 90"
              addonAfter="天"
            />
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
