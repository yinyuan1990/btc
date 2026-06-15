import { useEffect } from 'react';
import { Card, Form, InputNumber, Button, message, Spin, Descriptions, Tag, Divider, Alert } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { getOrderConfig, updateOrderConfig } from '@/api/config';

export default function OrderConfig() {
  const [form] = Form.useForm();
  const queryClient = useQueryClient();

  const { data, isLoading } = useQuery({
    queryKey: ['order-config'],
    queryFn: getOrderConfig,
  });

  const configValue = data?.data?.value || data?.data || {};

  useEffect(() => {
    if (configValue && Object.keys(configValue).length > 0) {
      form.setFieldsValue(configValue);
    }
  }, [configValue, form]);

  const updateMutation = useMutation({
    mutationFn: updateOrderConfig,
    onSuccess: () => {
      message.success('保存成功');
      queryClient.invalidateQueries({ queryKey: ['order-config'] });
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
      <Card title="当前配置" style={{ marginBottom: 16 }}>
        <Descriptions column={3} bordered size="small">
          <Descriptions.Item label="最小订单金额(USDT)">
            <Tag color="blue" style={{ fontSize: 14 }}>{configValue.min_amount ?? '-'}</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="最大订单金额(USDT)">
            <Tag color="blue" style={{ fontSize: 14 }}>{configValue.max_amount ?? '-'}</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="付款超时(分钟)">
            <Tag color="orange" style={{ fontSize: 14 }}>{configValue.timeout ?? '-'}</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="待付款超时→自动取消(分钟)">
            <Tag color="red" style={{ fontSize: 14 }}>{configValue.auto_cancel_timeout ?? '-'}</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="已付款超时→自动仲裁(分钟)">
            <Tag color="volcano" style={{ fontSize: 14 }}>{configValue.paid_timeout ?? '-'}</Tag>
          </Descriptions.Item>
          <Descriptions.Item label="更新时间">
            {data?.data?.updated_at || '-'}
          </Descriptions.Item>
        </Descriptions>
      </Card>

      <Card
        title="📖 订单超时规则说明（请仔细阅读）"
        size="small"
        style={{ marginBottom: 16, background: '#fffbe6', border: '1px solid #ffe58f' }}
      >
        <Alert
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
          message="买U和卖U订单的超时规则完全一致，区别仅在于谁是CNY付款方。定时任务每分钟执行一次检查。"
        />

        <div style={{ fontSize: 13, lineHeight: '2.2em', marginBottom: 16 }}>
          <div style={{ fontWeight: 'bold', fontSize: 14, marginBottom: 4 }}>完整订单生命周期：</div>
          <div><Tag color="blue">状态0 待匹配</Tag> → 系统匹配承兑商挂单 → <Tag color="orange">状态1 待付款/已锁定</Tag></div>
          <div style={{ paddingLeft: 28, color: '#cf1322' }}>
            ⏱ 开始倒计时 <Tag color="red">待付款超时</Tag>，前端展示给付款方看
          </div>
          <div style={{ paddingLeft: 28, color: '#cf1322' }}>
            ❌ 超时未付款 → <strong>系统自动取消订单</strong>，冻结的USDT退还承兑商保证金
          </div>

          <div style={{ marginTop: 12 }}><Tag color="orange">状态1 待付款</Tag> → 付款方点击"我已付款" → <Tag color="cyan">状态2 已付款/待放币</Tag></div>
          <div style={{ paddingLeft: 28, color: '#d46b08' }}>
            ⏱ 开始新倒计时 <Tag color="volcano">已付款超时</Tag>，前端展示给双方看
          </div>
          <div style={{ paddingLeft: 28, color: '#d46b08' }}>
            ⚠️ 超时承兑商未放币 → <strong>系统自动转入仲裁</strong>，客服介入处理
          </div>

          <div style={{ marginTop: 12 }}><Tag color="cyan">状态2 已付款</Tag> → 承兑商确认放币 → <Tag color="green">状态3 已完成</Tag></div>
        </div>

        <Alert
          type="warning"
          showIcon
          style={{ marginBottom: 12 }}
          message={<span>
            <strong>关于"付款超时时间"和"待付款超时→自动取消"的区别：</strong><br/>
            "付款超时时间"控制前端倒计时展示，到期后提示已超时但不会立即取消；<br/>
            "待付款超时→自动取消"控制后端定时任务，到期后真正执行取消。<br/>
            建议：<strong>付款超时 ≤ 自动取消超时</strong>（例如15分钟倒计时，30分钟自动取消）
          </span>}
        />

        <div style={{ fontSize: 13, lineHeight: '2em' }}>
          <div style={{ fontWeight: 'bold', fontSize: 14, marginBottom: 4 }}>买U订单示例（会员买USDT）：</div>
          <div style={{ paddingLeft: 12 }}>付款方 = <Tag color="blue">会员</Tag>（付CNY），收款方 = <Tag color="green">承兑商</Tag>（收CNY后放USDT）</div>
          <div style={{ paddingLeft: 12 }}>待付款超时 → 自动取消 → USDT退还给承兑商保证金</div>
          <div style={{ paddingLeft: 12 }}>已付款超时 → 自动仲裁 → 客服核实会员是否真的付了钱</div>
        </div>
        <div style={{ fontSize: 13, lineHeight: '2em', marginTop: 8 }}>
          <div style={{ fontWeight: 'bold', fontSize: 14, marginBottom: 4 }}>卖U订单示例（会员卖USDT / 外汇卖U）：</div>
          <div style={{ paddingLeft: 12 }}>付款方 = <Tag color="green">承兑商</Tag>（付CNY），收款方 = <Tag color="blue">会员/外汇平台</Tag></div>
          <div style={{ paddingLeft: 12 }}>待付款超时 → 自动取消 → USDT退还</div>
          <div style={{ paddingLeft: 12 }}>已付款超时 → 自动仲裁 → 客服核实承兑商是否已放币</div>
        </div>
      </Card>

      <Card title="修改订单配置">
        <Form
          form={form}
          layout="vertical"
          onFinish={handleSubmit}
          style={{ maxWidth: 600 }}
        >
          <Form.Item
            label="最小订单金额（USDT）"
            name="min_amount"
            rules={[{ required: true, message: '请输入最小金额' }]}
            extra="外汇平台/C2C下单时，USDT金额不能低于此值。如设为10即最低交易10U"
          >
            <InputNumber
              min={0}
              style={{ width: '100%' }}
              placeholder="如: 10"
            />
          </Form.Item>

          <Form.Item
            label="最大订单金额（USDT）"
            name="max_amount"
            rules={[{ required: true, message: '请输入最大金额' }]}
          >
            <InputNumber
              min={0}
              style={{ width: '100%' }}
              placeholder="如: 50000"
            />
          </Form.Item>

          <Divider orientation="left">阶段一：待付款</Divider>

          <Form.Item
            label="付款超时时间（分钟）— 前端倒计时展示"
            name="timeout"
            rules={[{ required: true, message: '请输入付款超时时间' }]}
            extra="展示给买家的倒计时，提示在此时间内完成付款"
          >
            <InputNumber
              min={1}
              style={{ width: '100%' }}
              placeholder="如: 15"
            />
          </Form.Item>

          <Form.Item
            label="待付款超时 → 自动取消（分钟）"
            name="auto_cancel_timeout"
            rules={[{ required: true, message: '请输入自动取消超时' }]}
            extra="订单匹配锁定后，超过此时间未付款 → 系统自动取消订单，冻结资产退还承兑商。定时任务每分钟检查"
          >
            <InputNumber
              min={1}
              style={{ width: '100%' }}
              placeholder="如: 30"
            />
          </Form.Item>

          <Divider orientation="left">阶段二：已付款/待放币</Divider>

          <Form.Item
            label="已付款超时 → 自动转仲裁（分钟）"
            name="paid_timeout"
            rules={[{ required: true, message: '请输入已付款超时时间' }]}
            extra="买家已确认付款后，超过此时间承兑商未放币 → 系统自动转入仲裁，客服介入处理。定时任务每分钟检查"
          >
            <InputNumber
              min={1}
              style={{ width: '100%' }}
              placeholder="如: 120"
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
