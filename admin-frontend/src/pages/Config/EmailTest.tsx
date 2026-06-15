import { useState } from 'react';
import { Card, Form, Input, Button, message, Descriptions, Tag, Alert, Spin } from 'antd';
import { useQuery } from '@tanstack/react-query';
import { MailOutlined, SendOutlined, CheckCircleOutlined, CloseCircleOutlined } from '@ant-design/icons';
import request from '@/lib/request';

export default function EmailTest() {
  const [form] = Form.useForm();
  const [sending, setSending] = useState(false);
  const [result, setResult] = useState<{ success: boolean; message: string; data?: any } | null>(null);

  const { data: configData, isLoading } = useQuery({
    queryKey: ['email-config'],
    queryFn: () => request.get('/admin/config/email'),
  });

  const emailConfig = configData?.data || {};

  const handleSend = async () => {
    try {
      const values = await form.validateFields();
      setSending(true);
      setResult(null);

      const res = await request.post('/admin/config/email/test', { to: values.to }, {
        skipGlobalErrorHandler: true,
      } as any);

      setResult({
        success: true,
        message: res.message || '测试邮件已发送',
        data: res.data,
      });
      message.success('测试邮件发送成功，请检查收件箱');
    } catch (err: any) {
      const errMsg = err?.response?.data?.message || err?.message || '发送失败';
      setResult({
        success: false,
        message: errMsg,
        data: err?.response?.data?.data,
      });
      message.error(errMsg);
    } finally {
      setSending(false);
    }
  };

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>
        <MailOutlined style={{ marginRight: 8 }} />
        邮箱配置测试
      </h2>

      <Card title="当前邮箱配置" style={{ marginBottom: 24 }}>
        {isLoading ? (
          <Spin />
        ) : (
          <Descriptions column={2} bordered size="small">
            <Descriptions.Item label="SMTP服务器">{emailConfig.host}</Descriptions.Item>
            <Descriptions.Item label="端口">{emailConfig.port}</Descriptions.Item>
            <Descriptions.Item label="发信账号">{emailConfig.username}</Descriptions.Item>
            <Descriptions.Item label="加密方式">
              <Tag color="blue">{emailConfig.encryption?.toUpperCase()}</Tag>
            </Descriptions.Item>
            <Descriptions.Item label="发件人地址">{emailConfig.from_address}</Descriptions.Item>
            <Descriptions.Item label="发件人名称">{emailConfig.from_name}</Descriptions.Item>
          </Descriptions>
        )}
      </Card>

      <Card title="发送测试邮件">
        <Form form={form} layout="inline" onFinish={handleSend}>
          <Form.Item
            name="to"
            label="收件邮箱"
            rules={[
              { required: true, message: '请输入收件邮箱' },
              { type: 'email', message: '请输入有效的邮箱地址' },
            ]}
            style={{ flex: 1 }}
          >
            <Input
              placeholder="输入接收测试邮件的邮箱地址"
              prefix={<MailOutlined />}
              size="large"
            />
          </Form.Item>
          <Form.Item>
            <Button
              type="primary"
              htmlType="submit"
              icon={<SendOutlined />}
              loading={sending}
              size="large"
            >
              发送测试
            </Button>
          </Form.Item>
        </Form>

        {result && (
          <div style={{ marginTop: 24 }}>
            <Alert
              type={result.success ? 'success' : 'error'}
              icon={result.success ? <CheckCircleOutlined /> : <CloseCircleOutlined />}
              message={result.success ? '发送成功' : '发送失败'}
              description={result.message}
              showIcon
            />
          </div>
        )}
      </Card>
    </div>
  );
}
