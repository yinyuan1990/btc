import { useState, useEffect } from 'react';
import { Card, Button, Input, Form, message, Alert, Steps, Typography, Space, Tag, Modal, Divider, QRCode } from 'antd';
import { SafetyCertificateOutlined, CheckCircleOutlined, LockOutlined } from '@ant-design/icons';
import request from '@/lib/request';

const { Title, Text, Paragraph } = Typography;

export default function SecurityPage() {
  const [twoFaEnabled, setTwoFaEnabled] = useState(false);
  const [setupData, setSetupData] = useState<{ secret: string; qr_url: string } | null>(null);
  const [setupStep, setSetupStep] = useState(0);
  const [verifyCode, setVerifyCode] = useState('');
  const [loading, setLoading] = useState(false);
  const [disableCode, setDisableCode] = useState('');
  const [changePwdOpen, setChangePwdOpen] = useState(false);
  const [pwdForm] = Form.useForm();

  const fetchStatus = async () => {
    try {
      const res: any = await request.get('/admin/2fa/status');
      setTwoFaEnabled(res.data?.enabled || false);
    } catch {}
  };

  useEffect(() => { fetchStatus(); }, []);

  const handleSetup = async () => {
    setLoading(true);
    try {
      const res: any = await request.post('/admin/2fa/setup');
      setSetupData(res.data);
      setSetupStep(1);
    } catch {}
    setLoading(false);
  };

  const handleEnable = async () => {
    if (verifyCode.length !== 6) { message.warning('请输入6位验证码'); return; }
    setLoading(true);
    try {
      await request.post('/admin/2fa/enable', { code: verifyCode });
      message.success('Google验证已启用');
      setSetupData(null);
      setSetupStep(0);
      setVerifyCode('');
      fetchStatus();
    } catch {}
    setLoading(false);
  };

  const handleDisable = async () => {
    if (disableCode.length !== 6) { message.warning('请输入6位验证码'); return; }
    setLoading(true);
    try {
      await request.post('/admin/2fa/disable', { code: disableCode });
      message.success('Google验证已关闭');
      setDisableCode('');
      fetchStatus();
    } catch {}
    setLoading(false);
  };

  const handleChangePassword = async () => {
    try {
      const values = await pwdForm.validateFields();
      if (values.new_password !== values.confirm_password) {
        message.error('两次密码不一致');
        return;
      }
      await request.post('/admin/change-password', {
        old_password: values.old_password,
        new_password: values.new_password,
        google_code: values.google_code,
      });
      message.success('密码修改成功');
      setChangePwdOpen(false);
      pwdForm.resetFields();
    } catch {}
  };

  return (
    <div>
      <Title level={4}>安全设置</Title>

      <Card title={<><SafetyCertificateOutlined /> Google Authenticator (2FA)</>} style={{ marginBottom: 16 }}>
        <div style={{ marginBottom: 16 }}>
          <Text>当前状态：</Text>
          {twoFaEnabled ? (
            <Tag color="green" icon={<CheckCircleOutlined />}>已启用</Tag>
          ) : (
            <Tag color="red">未启用</Tag>
          )}
        </div>

        {!twoFaEnabled && !setupData && (
          <div>
            <Alert
              message="安全建议"
              description="强烈建议开启Google验证（2FA）。更换私钥、修改密码等敏感操作需要Google验证码确认。"
              type="warning"
              showIcon
              style={{ marginBottom: 16 }}
            />
            <Button type="primary" size="large" onClick={handleSetup} loading={loading}>
              开始绑定 Google Authenticator
            </Button>
          </div>
        )}

        {!twoFaEnabled && setupData && (
          <div>
            <Steps current={setupStep} size="small" style={{ marginBottom: 24 }}>
              <Steps.Step title="获取密钥" />
              <Steps.Step title="扫码绑定" />
              <Steps.Step title="验证确认" />
            </Steps>

            <Card type="inner" style={{ marginBottom: 16 }}>
              <div style={{ textAlign: 'center', marginBottom: 16 }}>
                <Paragraph>使用 Google Authenticator App 扫描下方二维码</Paragraph>
                <QRCode value={setupData.qr_url} size={200} style={{ margin: '0 auto' }} />
              </div>
              <Divider />
              <div style={{ textAlign: 'center' }}>
                <Text type="secondary">或手动输入密钥：</Text>
                <br />
                <Text code copyable style={{ fontSize: 16 }}>{setupData.secret}</Text>
              </div>
            </Card>

            <Space>
              <Input
                placeholder="输入App上显示的6位验证码"
                value={verifyCode}
                onChange={(e) => setVerifyCode(e.target.value)}
                maxLength={6}
                style={{ width: 250 }}
              />
              <Button type="primary" onClick={handleEnable} loading={loading}>
                验证并启用
              </Button>
              <Button onClick={() => { setSetupData(null); setSetupStep(0); }}>取消</Button>
            </Space>
          </div>
        )}

        {twoFaEnabled && (
          <div>
            <Alert
              message="Google验证已启用"
              description="更换私钥、修改密码等敏感操作将要求输入Google验证码。"
              type="success"
              showIcon
              style={{ marginBottom: 16 }}
            />
            <Space>
              <Input
                placeholder="输入6位验证码以关闭"
                value={disableCode}
                onChange={(e) => setDisableCode(e.target.value)}
                maxLength={6}
                style={{ width: 250 }}
              />
              <Button danger onClick={handleDisable} loading={loading}>关闭 Google 验证</Button>
            </Space>
          </div>
        )}
      </Card>

      <Card title={<><LockOutlined /> 修改登录密码</>}>
        <Alert
          message={twoFaEnabled ? '修改密码需要Google验证码确认' : '建议先启用Google验证再修改密码'}
          type="info"
          showIcon
          style={{ marginBottom: 16 }}
        />
        <Button type="primary" icon={<LockOutlined />} onClick={() => setChangePwdOpen(true)}>修改密码</Button>
      </Card>

      <Modal title="修改登录密码" open={changePwdOpen} onCancel={() => setChangePwdOpen(false)} onOk={handleChangePassword} width={400}>
        <Form form={pwdForm} layout="vertical">
          <Form.Item name="old_password" label="原密码" rules={[{ required: true }]}>
            <Input.Password placeholder="原密码" />
          </Form.Item>
          <Form.Item name="new_password" label="新密码" rules={[{ required: true }, { min: 6, message: '至少6位' }]}>
            <Input.Password placeholder="新密码" maxLength={32} />
          </Form.Item>
          <Form.Item name="confirm_password" label="确认新密码" dependencies={['new_password']}
            rules={[{ required: true }, ({ getFieldValue }) => ({
              validator(_, value) {
                if (!value || getFieldValue('new_password') === value) return Promise.resolve();
                return Promise.reject(new Error('两次密码不一致'));
              },
            })]}>
            <Input.Password placeholder="再次输入" maxLength={32} />
          </Form.Item>
          {twoFaEnabled && (
            <Form.Item name="google_code" label="Google验证码" rules={[{ required: true }]}>
              <Input placeholder="6位验证码" maxLength={6} />
            </Form.Item>
          )}
        </Form>
      </Modal>
    </div>
  );
}
