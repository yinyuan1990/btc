import { useState, useEffect } from 'react';
import { Card, Form, Input, Button, message, Descriptions, Tag, Alert, Radio, Space, Spin, Switch, Divider } from 'antd';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import { MessageOutlined, SendOutlined, CheckCircleOutlined, CloseCircleOutlined, MailOutlined } from '@ant-design/icons';
import request from '@/lib/request';

const { TextArea } = Input;

export default function SmsConfig() {
  const [testForm] = Form.useForm();
  const queryClient = useQueryClient();
  const [sending, setSending] = useState(false);
  const [testResult, setTestResult] = useState<{ success: boolean; message: string } | null>(null);
  const [toggling, setToggling] = useState(false);

  const { data: configData, isLoading } = useQuery({
    queryKey: ['sms-config'],
    queryFn: () => request.get('/admin/config/sms'),
  });

  const smsConfig = configData?.data || {};
  const templates: string[] = smsConfig.templates || [];
  const [selectedIndex, setSelectedIndex] = useState<number | null>(null);
  const activeIndex = selectedIndex ?? smsConfig.selected_index ?? 0;

  // Order notify templates
  const { data: notifyData, isLoading: notifyLoading } = useQuery({
    queryKey: ['order-notify-templates'],
    queryFn: () => request.get('/admin/config/order-notify-templates'),
  });

  const notifyTemplates = notifyData?.data?.templates || {};
  const notifyVars = notifyData?.data?.variables || [];

  const [matchedSubject, setMatchedSubject] = useState('');
  const [matchedBody, setMatchedBody] = useState('');
  const [paidSubject, setPaidSubject] = useState('');
  const [paidBody, setPaidBody] = useState('');

  useEffect(() => {
    if (notifyTemplates.order_matched) {
      setMatchedSubject(notifyTemplates.order_matched.subject || '');
      setMatchedBody(notifyTemplates.order_matched.body || '');
    }
    if (notifyTemplates.buyer_paid) {
      setPaidSubject(notifyTemplates.buyer_paid.subject || '');
      setPaidBody(notifyTemplates.buyer_paid.body || '');
    }
  }, [notifyTemplates.order_matched?.subject, notifyTemplates.buyer_paid?.subject]);

  const saveMutation = useMutation({
    mutationFn: (index: number) => request.post('/admin/config/sms', { index }),
    onSuccess: () => {
      message.success('模板已保存');
      queryClient.invalidateQueries({ queryKey: ['sms-config'] });
    },
    onError: (err: any) => message.error(err?.message || '保存失败'),
  });

  const saveNotifyMutation = useMutation({
    mutationFn: (templates: any) => request.post('/admin/config/order-notify-templates', { templates }),
    onSuccess: () => {
      message.success('通知模板已保存');
      queryClient.invalidateQueries({ queryKey: ['order-notify-templates'] });
    },
    onError: (err: any) => message.error(err?.message || '保存失败'),
  });

  const handleToggleTestMode = async (enabled: boolean) => {
    setToggling(true);
    try {
      await request.post('/admin/config/sms/toggle-test-mode', { enabled }, { skipGlobalErrorHandler: true } as any);
      message.success(`短信测试模式已${enabled ? '开启' : '关闭'}`);
      queryClient.invalidateQueries({ queryKey: ['sms-config'] });
    } catch (err: any) {
      message.error(err?.response?.data?.message || '操作失败');
    } finally {
      setToggling(false);
    }
  };

  const handleSave = () => saveMutation.mutate(activeIndex);

  const handleSaveNotify = () => {
    saveNotifyMutation.mutate({
      order_matched: { subject: matchedSubject, body: matchedBody },
      buyer_paid: { subject: paidSubject, body: paidBody },
    });
  };

  const handleTest = async () => {
    try {
      const values = await testForm.validateFields();
      setSending(true);
      setTestResult(null);
      const res = await request.post('/admin/config/sms/test', { phone: values.phone }, { skipGlobalErrorHandler: true } as any);
      setTestResult({ success: true, message: `发送成功: ${res.data?.content || ''}` });
      message.success('测试短信已发送');
    } catch (err: any) {
      const errMsg = err?.response?.data?.message || err?.message || '发送失败';
      setTestResult({ success: false, message: errMsg });
      message.error(errMsg);
    } finally {
      setSending(false);
    }
  };

  return (
    <div>
      <h2 style={{ marginBottom: 24 }}>
        <MessageOutlined style={{ marginRight: 8 }} />
        短信 & 通知配置
      </h2>

      <Card title="短信通道 & 测试模式" style={{ marginBottom: 24 }}>
        {isLoading ? (
          <Spin />
        ) : (
          <>
            <Descriptions column={2} bordered size="small">
              <Descriptions.Item label="短信网关">
                <Tag color="blue">{smsConfig.gateway?.toUpperCase()}</Tag>
              </Descriptions.Item>
              <Descriptions.Item label="SpCode">{smsConfig.sp_code}</Descriptions.Item>
              <Descriptions.Item label="登录名">{smsConfig.login_name}</Descriptions.Item>
              <Descriptions.Item label="短信用途">
                <Tag color="purple">仅用于注册验证码</Tag>
              </Descriptions.Item>
            </Descriptions>
            <div style={{ marginTop: 16, display: 'flex', alignItems: 'center', gap: 12 }}>
              <span style={{ fontWeight: 500 }}>短信测试模式：</span>
              <Switch
                checked={smsConfig.test_mode}
                onChange={handleToggleTestMode}
                loading={toggling}
                checkedChildren="开"
                unCheckedChildren="关"
              />
              <span style={{ color: '#888', fontSize: 13 }}>
                {smsConfig.test_mode
                  ? '开启中 — 不真发短信，验证码用 000000'
                  : '已关闭 — 短信将真实发送，会消耗余额'}
              </span>
            </div>
          </>
        )}
      </Card>

      <Card title="注册短信模板（仅注册使用）" style={{ marginBottom: 24 }}>
        {isLoading ? (
          <Spin />
        ) : (
          <>
            <Alert
              type="info"
              message="以下模板为华信短信平台免费模板。短信仅用于注册发验证码，其他验证（修改密码、交易密码等）均使用邮箱。"
              style={{ marginBottom: 16 }}
            />
            <Radio.Group value={activeIndex} onChange={(e) => setSelectedIndex(e.target.value)} style={{ width: '100%' }}>
              <Space direction="vertical" style={{ width: '100%' }}>
                {templates.map((tpl: string, idx: number) => (
                  <Radio
                    key={idx}
                    value={idx}
                    style={{
                      padding: '12px 16px',
                      border: '1px solid',
                      borderColor: activeIndex === idx ? '#1677ff' : '#d9d9d9',
                      borderRadius: 8,
                      width: '100%',
                      backgroundColor: activeIndex === idx ? '#e6f4ff' : 'transparent',
                    }}
                  >
                    <span style={{ fontSize: 15 }}>{tpl}</span>
                  </Radio>
                ))}
              </Space>
            </Radio.Group>
            <div style={{ marginTop: 16 }}>
              <Button type="primary" onClick={handleSave} loading={saveMutation.isPending}>
                保存模板
              </Button>
            </div>
          </>
        )}
      </Card>

      <Card
        title={<><MailOutlined style={{ marginRight: 8 }} />订单通知邮件模板</>}
        style={{ marginBottom: 24 }}
      >
        {notifyLoading ? (
          <Spin />
        ) : (
          <>
            <Alert
              type="info"
              message={`订单匹配成功、买家付款等通知统一通过邮件发送。可用变量：${notifyVars.join('、')}`}
              style={{ marginBottom: 16 }}
            />

            <Divider orientation="left">订单匹配成功通知</Divider>
            <div style={{ marginBottom: 12 }}>
              <label style={{ fontWeight: 500, display: 'block', marginBottom: 4 }}>邮件主题</label>
              <Input value={matchedSubject} onChange={(e) => setMatchedSubject(e.target.value)} placeholder="新订单匹配通知" />
            </div>
            <div style={{ marginBottom: 16 }}>
              <label style={{ fontWeight: 500, display: 'block', marginBottom: 4 }}>邮件内容</label>
              <TextArea rows={4} value={matchedBody} onChange={(e) => setMatchedBody(e.target.value)} placeholder="您有新订单已匹配成功..." />
            </div>

            <Divider orientation="left">买家付款通知</Divider>
            <div style={{ marginBottom: 12 }}>
              <label style={{ fontWeight: 500, display: 'block', marginBottom: 4 }}>邮件主题</label>
              <Input value={paidSubject} onChange={(e) => setPaidSubject(e.target.value)} placeholder="买家付款通知" />
            </div>
            <div style={{ marginBottom: 16 }}>
              <label style={{ fontWeight: 500, display: 'block', marginBottom: 4 }}>邮件内容</label>
              <TextArea rows={4} value={paidBody} onChange={(e) => setPaidBody(e.target.value)} placeholder="订单买家已确认付款..." />
            </div>

            <Button type="primary" onClick={handleSaveNotify} loading={saveNotifyMutation.isPending}>
              保存通知模板
            </Button>
          </>
        )}
      </Card>

      <Card title="发送测试短信">
        <Form form={testForm} layout="inline" onFinish={handleTest}>
          <Form.Item name="phone" label="手机号" rules={[{ required: true, message: '请输入手机号' }]} style={{ flex: 1 }}>
            <Input placeholder="输入接收测试短信的手机号" prefix={<MessageOutlined />} size="large" />
          </Form.Item>
          <Form.Item>
            <Button type="primary" htmlType="submit" icon={<SendOutlined />} loading={sending} size="large">
              发送测试
            </Button>
          </Form.Item>
        </Form>
        {testResult && (
          <div style={{ marginTop: 24 }}>
            <Alert
              type={testResult.success ? 'success' : 'error'}
              icon={testResult.success ? <CheckCircleOutlined /> : <CloseCircleOutlined />}
              message={testResult.success ? '发送成功' : '发送失败'}
              description={testResult.message}
              showIcon
            />
          </div>
        )}
      </Card>
    </div>
  );
}
