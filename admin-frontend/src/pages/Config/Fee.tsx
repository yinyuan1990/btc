import React from 'react';
import { Card, Form, InputNumber, Button, message, Spin, Row, Col, Descriptions, Tag } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getFeeConfig, updateFeeConfig } from '@/api/config';

export default function FeeConfig() {
  const [form] = Form.useForm();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['fee-config'],
    queryFn: getFeeConfig,
  });

  const configValue = data?.data?.value || data?.data || {};

  React.useEffect(() => {
    if (configValue && Object.keys(configValue).length > 0) {
      form.setFieldsValue(configValue);
    }
  }, [configValue, form]);

  const updateMutation = useMutation({
    mutationFn: updateFeeConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['fee-config'] });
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
    <Card title="当前手续费配置" style={{ marginBottom: 16 }}>
      <Descriptions column={2} bordered size="small">
        <Descriptions.Item label="USDT提现手续费(%)">
          <Tag color="blue" style={{ fontSize: 14 }}>{configValue.usdt_withdraw_ratio ?? configValue.withdraw_fee_rate ?? '-'}</Tag>
        </Descriptions.Item>
        <Descriptions.Item label="更新时间">{data?.data?.updated_at || '-'}</Descriptions.Item>
      </Descriptions>
    </Card>
    <Card title="修改手续费配置">
      <Form
        form={form}
        layout="vertical"
        onFinish={handleSubmit}
        initialValues={configValue}
        style={{ maxWidth: 800 }}
      >
        <Card type="inner" title="USDT提现手续费" style={{ marginBottom: 24 }}>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item
                label="固定手续费（USDT）"
                name="usdt_withdraw_fixed"
                rules={[{ required: true, message: '请输入固定手续费' }]}
              >
                <InputNumber
                  min={0}
                  style={{ width: '100%' }}
                  placeholder="请输入固定手续费"
                />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item
                label="比例手续费（%）"
                name="usdt_withdraw_ratio"
                rules={[{ required: true, message: '请输入比例手续费' }]}
              >
                <InputNumber
                  min={0}
                  max={100}
                  style={{ width: '100%' }}
                  placeholder="请输入比例手续费"
                />
              </Form.Item>
            </Col>
          </Row>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item
                label="最低手续费（USDT）"
                name="usdt_withdraw_min"
                rules={[{ required: true, message: '请输入最低手续费' }]}
              >
                <InputNumber
                  min={0}
                  style={{ width: '100%' }}
                  placeholder="请输入最低手续费"
                />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item
                label="最高手续费（USDT）"
                name="usdt_withdraw_max"
                rules={[{ required: true, message: '请输入最高手续费' }]}
              >
                <InputNumber
                  min={0}
                  style={{ width: '100%' }}
                  placeholder="请输入最高手续费"
                />
              </Form.Item>
            </Col>
          </Row>
        </Card>

        <Card type="inner" title="CNY提现手续费" style={{ marginBottom: 24 }}>
          <Row gutter={16}>
            <Col span={12}>
              <Form.Item
                label="固定手续费（CNY）"
                name="cny_withdraw_fixed"
                rules={[{ required: true, message: '请输入固定手续费' }]}
              >
                <InputNumber
                  min={0}
                  style={{ width: '100%' }}
                  placeholder="请输入固定手续费"
                />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item
                label="比例手续费（%）"
                name="cny_withdraw_ratio"
                rules={[{ required: true, message: '请输入比例手续费' }]}
              >
                <InputNumber
                  min={0}
                  max={100}
                  style={{ width: '100%' }}
                  placeholder="请输入比例手续费"
                />
              </Form.Item>
            </Col>
          </Row>
        </Card>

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
