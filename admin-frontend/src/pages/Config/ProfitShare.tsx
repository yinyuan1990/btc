import { useEffect } from 'react';
import { Card, Form, InputNumber, Button, message, Spin, Descriptions, Tag, Row, Col, Divider, Alert } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getProfitShareConfig, updateProfitShareConfig } from '@/api/config';

export default function ProfitShareConfig() {
  const [form] = Form.useForm();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['profit-share-config'],
    queryFn: getProfitShareConfig,
  });

  const configValue = data?.data?.value || data?.data || {};

  useEffect(() => {
    if (configValue && Object.keys(configValue).length > 0) {
      form.setFieldsValue(configValue);
    }
  }, [configValue, form]);

  const updateMutation = useMutation({
    mutationFn: updateProfitShareConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['profit-share-config'] });
    },
    onError: (err: any) => {
      message.error(err?.message || '保存失败');
    },
  });

  const handleSubmit = (values: any) => {
    const buyTotal = (values.buy_merchant_rate || 0) + (values.buy_general_agent_rate || 0) + (values.buy_agent_rate || 0) + (values.buy_platform_rate || 0);
    const sellTotal = (values.sell_merchant_rate || 0) + (values.sell_platform_rate || 0);

    if (Math.abs(buyTotal - 100) > 0.01) {
      message.error(`买U分润比例之和必须等于100%，当前为 ${buyTotal}%`);
      return;
    }
    if (Math.abs(sellTotal - 100) > 0.01) {
      message.error(`卖U分润比例之和必须等于100%，当前为 ${sellTotal}%`);
      return;
    }

    updateMutation.mutate({ value: values });
  };

  const buyMerchant = configValue.buy_merchant_rate ?? 50;
  const buyGeneralAgent = configValue.buy_general_agent_rate ?? 4.5;
  const buyAgent = configValue.buy_agent_rate ?? 3;
  const buyPlatform = configValue.buy_platform_rate ?? 42.5;
  const sellMerchant = configValue.sell_merchant_rate ?? 30;
  const sellPlatform = configValue.sell_platform_rate ?? 70;
  const buyTotal = buyMerchant + buyGeneralAgent + buyAgent + buyPlatform;
  const sellTotal = sellMerchant + sellPlatform;

  if (isLoading) {
    return <div style={{ textAlign: 'center', padding: 50 }}><Spin size="large" /></div>;
  }

  return (
    <div>
      <Card title="当前利润分配配置" style={{ marginBottom: 16 }}>
        <Row gutter={48}>
          <Col span={12}>
            <h4 style={{ marginBottom: 12, color: '#52c41a' }}>买U利润分配（四方）</h4>
            <Descriptions column={1} bordered size="small">
              <Descriptions.Item label="承兑商">
                <Tag color="green" style={{ fontSize: 14 }}>{buyMerchant}%</Tag>
              </Descriptions.Item>
              <Descriptions.Item label="总代理">
                <Tag color="blue" style={{ fontSize: 14 }}>{buyGeneralAgent}%</Tag>
                <span style={{ fontSize: 12, color: '#999' }}>（由OXPay私下结佣）</span>
              </Descriptions.Item>
              <Descriptions.Item label="上级代理">
                <Tag color="orange" style={{ fontSize: 14 }}>{buyAgent}%</Tag>
                <span style={{ fontSize: 12, color: '#999' }}>（仅一级，上级须为承兑商）</span>
              </Descriptions.Item>
              <Descriptions.Item label="平台">
                <Tag color="purple" style={{ fontSize: 14 }}>{buyPlatform}%</Tag>
              </Descriptions.Item>
              <Descriptions.Item label="合计">
                <Tag color={Math.abs(buyTotal - 100) < 0.01 ? 'blue' : 'red'} style={{ fontSize: 14 }}>
                  {buyTotal}%
                </Tag>
              </Descriptions.Item>
            </Descriptions>
          </Col>
          <Col span={12}>
            <h4 style={{ marginBottom: 12, color: '#fa8c16' }}>卖U利润分配（两方）</h4>
            <Descriptions column={1} bordered size="small">
              <Descriptions.Item label="承兑商">
                <Tag color="green" style={{ fontSize: 14 }}>{sellMerchant}%</Tag>
              </Descriptions.Item>
              <Descriptions.Item label="平台">
                <Tag color="purple" style={{ fontSize: 14 }}>{sellPlatform}%</Tag>
              </Descriptions.Item>
              <Descriptions.Item label="合计">
                <Tag color={Math.abs(sellTotal - 100) < 0.01 ? 'blue' : 'red'} style={{ fontSize: 14 }}>
                  {sellTotal}%
                </Tag>
              </Descriptions.Item>
            </Descriptions>
          </Col>
        </Row>
        <Alert
          style={{ marginTop: 16 }}
          type="info"
          showIcon
          message="利润来源说明"
          description="利润 = 展示汇率与实时汇率之间的价差换算成U。买U时：利润 = 会员付的法币 ÷ 实时汇率 − 购买U数量。卖U时：利润 = 锁定U数量 − 承兑商付的法币 ÷ 实时汇率。总代理分润由OXPay平台私下结佣，系统内不自动转账，仅记录比例。"
        />
      </Card>

      <Card title="修改利润分配配置">
        <Form form={form} layout="vertical" onFinish={handleSubmit} style={{ maxWidth: 900 }}>
          <Divider orientation="left">买U利润分配（四方之和 = 100%）</Divider>
          <Row gutter={16}>
            <Col span={6}>
              <Form.Item label="承兑商 (%)" name="buy_merchant_rate"
                rules={[{ required: true, message: '请输入' }]}>
                <InputNumber min={0} max={100} step={0.5} precision={1} style={{ width: '100%' }} placeholder="如 50" />
              </Form.Item>
            </Col>
            <Col span={6}>
              <Form.Item label="总代理 (%)" name="buy_general_agent_rate"
                rules={[{ required: true, message: '请输入' }]}
                extra="OXPay私下结佣">
                <InputNumber min={0} max={100} step={0.5} precision={1} style={{ width: '100%' }} placeholder="如 4.5" />
              </Form.Item>
            </Col>
            <Col span={6}>
              <Form.Item label="上级代理 (%)" name="buy_agent_rate"
                rules={[{ required: true, message: '请输入' }]}
                extra="仅一级，须为承兑商">
                <InputNumber min={0} max={100} step={0.5} precision={1} style={{ width: '100%' }} placeholder="如 3" />
              </Form.Item>
            </Col>
            <Col span={6}>
              <Form.Item label="平台 (%)" name="buy_platform_rate"
                rules={[{ required: true, message: '请输入' }]}>
                <InputNumber min={0} max={100} step={0.5} precision={1} style={{ width: '100%' }} placeholder="如 42.5" />
              </Form.Item>
            </Col>
          </Row>

          <Divider orientation="left">卖U利润分配（两方之和 = 100%）</Divider>
          <Row gutter={16}>
            <Col span={6}>
              <Form.Item label="承兑商 (%)" name="sell_merchant_rate"
                rules={[{ required: true, message: '请输入' }]}>
                <InputNumber min={0} max={100} step={0.5} precision={1} style={{ width: '100%' }} placeholder="如 30" />
              </Form.Item>
            </Col>
            <Col span={6}>
              <Form.Item label="平台 (%)" name="sell_platform_rate"
                rules={[{ required: true, message: '请输入' }]}>
                <InputNumber min={0} max={100} step={0.5} precision={1} style={{ width: '100%' }} placeholder="如 70" />
              </Form.Item>
            </Col>
          </Row>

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
